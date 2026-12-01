<?php

namespace App\Services;

use App\Models\KnowledgeBase;
use App\Models\OutletSetting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LaundryChatbotService
{
    public function __construct(
        protected CosineSimilarityService $cosineSimilarityService,
        protected OrderQueueService $orderQueueService,
        protected WhatsAppOrderService $whatsAppOrderService,
        protected ?LaundryPublicSummaryService $publicSummaryService = null,
    ) {}

    public function getReply(string $message, array $meta = []): array
    {
        $rawMessage = trim($message);
        $cleanMessage = $this->cleanMessage($message);
        $requestStartedAt = microtime(true);
        $checkpoint = $requestStartedAt;
        $timings = [];
        $mark = function (string $stage) use (&$checkpoint, &$timings): void {
            $now = microtime(true);
            $timings[$stage] = (int) round(($now - $checkpoint) * 1000);
            $checkpoint = $now;
        };
        $finalize = function (
            string $answer,
            float $score,
            ?string $matchedQuestion,
            string $category,
            string $intent,
            string $responseType,
            bool $isConfident,
            array $extra = [],
        ) use ($meta, $cleanMessage, $mark, $requestStartedAt, &$timings): array {
            if (! in_array($responseType, ['empty', 'moderation', 'out_of_domain'], true)) {
                $setting = OutletSetting::current();
                $hours = app(OutletOperatingHours::class);
                if ($hours->status($setting)['state'] === 'holiday') {
                    $notice = $hours->holidayReply($setting);
                    if (! str_contains($answer, $notice)) {
                        $answer = $notice."\n\n".$answer;
                    }
                }
            }
            $mark('finalize');

            $payload = $this->buildPayload(
                meta: $meta,
                answer: $answer,
                score: $score,
                matchedQuestion: $matchedQuestion,
                category: $category,
                intent: $intent,
                responseType: $responseType,
                isConfident: $isConfident,
            );
            $payload = array_merge(
                $payload,
                array_filter($extra, fn (mixed $value): bool => $value !== null),
            );

            if ($this->debugEnabled($meta) && ! array_key_exists('similarity_debug', $payload)) {
                $payload['similarity_debug'] = $this->buildBypassDebug($responseType);
            }

            $this->logTiming(
                message: $cleanMessage,
                meta: $meta,
                payload: $payload,
                startedAt: $requestStartedAt,
                timings: $timings,
            );

            return $payload;
        };

        $mark('clean_message');

        if ($rawMessage === '') {
            return $finalize(
                answer: $this->buildEmptyPromptReply(),
                score: 0,
                matchedQuestion: null,
                category: 'lainnya',
                intent: 'lainnya',
                responseType: 'empty',
                isConfident: false,
            );
        }

        $normalized = $this->normalizeMessage($cleanMessage);
        $intent = $this->detectIntent($normalized);
        $mark('normalize_and_intent');

        if ($moderationReply = $this->moderateLanguage($rawMessage)) {
            $mark('moderation_rule');

            return $finalize(
                answer: $moderationReply,
                score: 0,
                matchedQuestion: null,
                category: 'lainnya',
                intent: $intent,
                responseType: 'moderation',
                isConfident: false,
            );
        }

        if ($smallTalkReply = $this->handleSmallTalk($normalized)) {
            $mark('small_talk_rule');

            return $finalize(
                answer: $smallTalkReply,
                score: 0,
                matchedQuestion: null,
                category: 'lainnya',
                intent: $intent,
                responseType: 'small_talk',
                isConfident: false,
            );
        }

        if ($orderReply = $this->whatsAppOrderService->handleChat($rawMessage, $meta)) {
            $mark('order_flow');

            return $finalize(
                answer: $orderReply['answer'],
                score: 0,
                matchedQuestion: null,
                category: 'order',
                intent: 'order',
                responseType: $orderReply['response_type'],
                isConfident: true,
            );
        }

        if ($queueReply = $this->orderQueueService->resolveChatQueueReply($rawMessage, $meta['sender'] ?? null)) {
            $mark('queue_flow');

            return $finalize(
                answer: $queueReply['answer'],
                score: 0,
                matchedQuestion: null,
                category: 'status',
                intent: 'status',
                responseType: $queueReply['response_type'],
                isConfident: true,
                extra: [
                    'data' => $queueReply['data'] ?? null,
                    'interactive' => $queueReply['interactive'] ?? null,
                ],
            );
        }

        $contextService = app(ChatContextService::class);
        $faqContext = $contextService->getFaq($meta['sender'] ?? null);
        $retrievalMessage = $cleanMessage;
        if ($faqContext && $this->isFollowUp($normalized)) {
            $prefix = match ($faqContext['category'] ?? null) {
                'harga' => 'harga laundry ', 'promo' => 'promo laundry ',
                'perawatan' => 'perawatan laundry ', default => 'laundry ',
            };
            $retrievalMessage = $prefix.$cleanMessage;
            if (app(CustomerAnswerService::class)->subject($normalized) === null) {
                $retrievalMessage .= ' '.($faqContext['subject'] ?? '');
            }
        }

        $result = $this->cosineSimilarityService->getBestAnswer($retrievalMessage);
        $mark('fastapi_similarity');
        $score = (float) ($result['score'] ?? 0);
        $matchedQuestion = $result['matched_question'] ?? null;
        $category = $this->resolveCategory($normalized, $result['category'] ?? null, $intent);
        $isConfident = (bool) ($result['is_confident'] ?? ($score >= config('laundryaku.chatbot_threshold', 0.24)));
        $responseType = $isConfident ? 'matched' : 'clarification';
        if (($result['available'] ?? true) === false) {
            return $finalize('Maaf, informasi chatbot sementara tidak dapat diperiksa. Silakan coba lagi atau hubungi kasir.', 0, null, 'lainnya', $intent, 'service_unavailable', false);
        }
        if (! empty($result['matched_id'])) {
            $faq = KnowledgeBase::query()->customerVisible()->find($result['matched_id']);
            // Full restore can reuse a database ID for a different FAQ while NLP
            // still holds the previous snapshot. Verify identity before resolving.
            $expectedKey = $faq->canonical_key ?: mb_strtolower($faq->question);
            if (! $faq || $matchedQuestion !== $faq->question ||
                (array_key_exists('canonical_key', $result) && ($result['canonical_key'] ?? null) !== $expectedKey)) {
                app(KnowledgeBaseSyncService::class)->markDirty();

                return $finalize('Informasi sedang diperbarui. Silakan coba lagi atau konfirmasi ke kasir.', 0, null, 'lainnya', $intent, 'knowledge_unavailable', false);
            }
            $result['answer'] = $faq->answer;
            $result['response_key'] = $faq->response_key;
        }
        if (($result['resolution_path'] ?? '') === 'out_of_domain') {
            return $finalize($this->buildGeneralHelpReply(), $score, null, 'lainnya', 'lainnya', 'out_of_domain', false,
                $this->debugEnabled($meta) ? ['similarity_debug' => $this->buildSimilarityDebug($result)] : []);
        }
        if ($isConfident) {
            $contextService->rememberFaq($meta['sender'] ?? null, [
                'category' => $category,
                'subject' => app(CustomerAnswerService::class)->subject($retrievalMessage),
            ]);
        }

        $answer = $isConfident
            ? $this->buildConfidentReply($retrievalMessage, $intent, $category, $result)
            : $this->buildLowConfidenceReply($normalized, $intent, $category, $matchedQuestion, $score);
        $mark('compose_answer');

        return $finalize(
            answer: $answer,
            score: $score,
            matchedQuestion: $matchedQuestion,
            category: $category,
            intent: $intent,
            responseType: $responseType,
            isConfident: $isConfident,
            extra: $this->debugEnabled($meta) ? [
                'similarity_debug' => $this->buildSimilarityDebug($result),
            ] : [],
        );
    }

    protected function buildPayload(
        array $meta,
        string $answer,
        float $score,
        ?string $matchedQuestion,
        string $category,
        string $intent,
        string $responseType,
        bool $isConfident,
    ): array {
        return [
            'status' => 'success',
            'channel' => $meta['channel'] ?? 'api',
            'sender' => $meta['sender'] ?? null,
            'answer' => $answer,
            'score' => $score,
            'matched_question' => $matchedQuestion,
            'category' => $category,
            'intent' => $intent,
            'response_type' => $responseType,
            'is_confident' => $isConfident,
        ];
    }

    protected function debugEnabled(array $meta): bool
    {
        return filter_var($meta['debug'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    protected function buildSimilarityDebug(array $result): array
    {
        return [
            'used_fastapi_similarity' => true,
            'resolution_path' => $result['resolution_path'] ?? 'fastapi_cosine_similarity',
            'method' => $result['method'] ?? 'cosine',
            'score_components' => $result['score_components'] ?? [],
            'score_margin' => $result['score_margin'] ?? null,
            'knowledge_base_version' => $result['knowledge_base_version'] ?? null,
            'threshold' => $result['threshold'] ?? config('laundryaku.chatbot_threshold', 0.24),
            'data_count' => $result['data_count'] ?? null,
            'last_sync_at' => $result['last_sync_at'] ?? null,
            'last_sync_source' => $result['last_sync_source'] ?? null,
            'sync_age_seconds' => $result['sync_age_seconds'] ?? null,
            'is_stale' => $result['is_stale'] ?? null,
            'preprocessed_message' => $result['preprocessed_message'] ?? null,
            'top_matches' => $result['top_matches'] ?? [],
        ];
    }

    protected function buildBypassDebug(string $responseType): array
    {
        return [
            'used_fastapi_similarity' => false,
            'resolution_path' => $responseType,
            'note' => 'Respons ini diselesaikan oleh rule lokal sebelum memanggil FastAPI cosine similarity.',
        ];
    }

    protected function cleanMessage(string $message): string
    {
        return trim(preg_replace('/\s+/', ' ', $message) ?? '');
    }

    protected function normalizeMessage(string $message): string
    {
        $message = Str::of($message)
            ->lower()
            ->ascii()
            ->replaceMatches('/[^a-z0-9\s]/', ' ')
            ->squish()
            ->toString();

        $replacements = [
            'brp' => 'berapa',
            'hrg' => 'harga',
            'tarf' => 'tarif',
            'jg' => 'juga',
            'utk' => 'untuk',
            'yg' => 'yang',
            'dmn' => 'dimana',
            'dmna' => 'dimana',
            'dr' => 'dari',
            'gk' => 'tidak',
            'ga' => 'tidak',
            'gak' => 'tidak',
            'nggak' => 'tidak',
            'ngga' => 'tidak',
            'kalo' => 'kalau',
            'klo' => 'kalau',
            'bgt' => 'banget',
            'bsa' => 'bisa',
            'udh' => 'sudah',
            'sdh' => 'sudah',
            'byr' => 'bayar',
            'pke' => 'pakai',
            'makasi' => 'makasih',
            'mksh' => 'makasih',
            'jemputin' => 'jemput',
            'anter' => 'antar',
            'pickup' => 'jemput',
            'laundrynya' => 'laundry',
            'londri' => 'laundry',
            'gosok' => 'setrika',
            'nyetrika' => 'setrika',
        ];

        foreach ($replacements as $search => $replace) {
            $message = preg_replace('/\b'.preg_quote($search, '/').'\b/u', $replace, $message) ?? $message;
        }

        // Recognize common business suffixes before greetings and local intent rules.
        $message = preg_replace('/\b(alamat|lokasi|patokan|harga|tarif|biaya|promo|diskon|layanan|buka|tutup|kontak|pewangi|parfum|order|status)nya\b/u', '$1', $message) ?? $message;
        $message = preg_replace('/\bdi\s+mana\b/u', 'dimana', $message) ?? $message;

        return Str::of($message)->squish()->toString();
    }

    protected function moderateLanguage(string $normalized): ?string
    {
        $text = Str::lower(Str::ascii($normalized));
        $text = strtr($text, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a']);
        $text = preg_replace('/([a-z])\\1+/', '$1', $text) ?? $text;
        foreach (config('laundryaku.vulgar_keywords', []) as $keyword) {
            $letters = array_map(fn (string $letter): string => in_array($letter, ['a', 'i', 'u', 'e', 'o'], true)
                ? '(?:'.preg_quote($letter, '/').'|[*#]+)'
                : preg_quote($letter, '/'), str_split($keyword));
            $pattern = implode('[\\s._*-]*', $letters);
            if (preg_match_all('/(?<![a-z])'.$pattern.'(?![a-z])/u', $text, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as [$match, $offset]) {
                    // Only exempt an animal reference at this occurrence, never the whole message.
                    $before = substr($text, 0, $offset);
                    $after = substr($text, $offset + strlen($match));
                    $animalReference = in_array($keyword, ['anjing', 'asu', 'tai'], true)
                        && (preg_match('/\\b(?:bulu|kotoran|urin|hewan|peliharaan|bau|tai)(?:\\s+(?:dari|hewan|si))?\\s*$/', $before)
                            || preg_match('/^\\s+(?:peliharaan|piaraan|kucing|anjing)\\b/', $after));
                    $directedInsult = preg_match('/^\\s+(?:kau|kamu|lu|lo|loe|dasar|banget|sekali)\\b/', $after)
                        || preg_match('/\\b(?:dasar|kau|kamu|lu|lo|loe)\\s*$/', $before);
                    if ($animalReference && ! $directedInsult) {
                        continue;
                    }

                    return 'Saya siap membantu, tetapi mohon gunakan bahasa yang sopan. Jika ada keluhan laundry, jelaskan kendalanya agar saya bisa mengarahkan bantuan.';
                }
            }
        }

        return null;
    }

    protected function isFollowUp(string $text): bool
    {
        return count(explode(' ', $text)) <= 7
            && $this->containsAny($text, ['kalau', 'kalo', 'yang', 'berapa', 'reguler', 'express', 'setrika'])
            && ! $this->containsAny($text, ['alamat', 'buka', 'tutup', 'bayar', 'qris', 'status', 'antrean', 'antrian', 'komplain', 'promo', 'diskon']);
    }

    protected function handleSmallTalk(string $normalized): ?string
    {
        if ($this->isGreeting($normalized)) {
            return $this->pickVariant([
                'Halo, saya siap membantu informasi Laundryaku. Anda bisa tanya soal harga, layanan, promo, jam buka, estimasi selesai, atau status laundry.',
                'Halo, ada yang bisa saya bantu terkait Laundryaku? Saya bisa jelaskan tarif, layanan aktif, promo, dan progres laundry.',
                'Siap, saya bantu untuk kebutuhan Laundryaku. Silakan kirim pertanyaan Anda, misalnya harga kiloan, promo aktif, status order, atau informasi mesin.',
            ], $normalized);
        }

        if ($this->isThankYou($normalized)) {
            return $this->pickVariant([
                'Sama-sama. Jika masih ada yang ingin ditanyakan soal laundry, silakan lanjutkan.',
                'Dengan senang hati. Kalau perlu, saya juga bisa bantu cek layanan, promo, atau estimasi proses laundry.',
                'Siap. Jika Anda butuh informasi lain seputar Laundryaku, langsung kirim pertanyaannya saja.',
            ], $normalized);
        }

        if ($this->isBotCheck($normalized)) {
            return 'Bot Laundryaku aktif dan siap membantu. Silakan kirim pertanyaan terkait harga, layanan, promo, status laundry, atau informasi mesin.';
        }

        return null;
    }

    protected function detectIntent(string $normalized): string
    {
        return match (true) {
            $this->containsAny($normalized, ['promo', 'diskon', 'voucher', 'potongan harga', 'cashback', 'jumat berkah', 'kupon', 'member', 'stempel', 'langganan']) => 'promo',
            $this->containsAny($normalized, ['harga', 'biaya', 'tarif', 'murah', 'mahal', 'berapaan', 'pricelist', 'ongkos', 'biaya tambahan', 'spotting']) => 'harga',
            $this->containsAny($normalized, [
                'layanan', 'kiloan', 'satuan', 'express', 'setrika', 'sepatu', 'selimut',
                'bed cover', 'bedcover', 'karpet', 'boneka', 'jas', 'kebaya', 'gorden',
                'helm', 'jaket', 'sprei', 'tas', 'stroller', 'item', 'cuci',
                'mukena', 'sajadah', 'sarung', 'peci', 'songkok', 'gamis', 'abaya',
                'koko', 'kurta', 'batik', 'songket', 'dasi', 'blazer', 'seragam',
                'dinas', 'jersey', 'dry fit', 'down jacket', 'bulu angsa', 'vacuum', 'vakum', 'hanger',
            ]) => 'layanan',
            $this->containsAny($normalized, ['status', 'progress', 'progres', 'selesai', 'estimasi', 'siap ambil', 'siap diambil', 'antrian', 'antrean', 'cek order']) => 'status',
            $this->containsAny($normalized, ['order', 'pesan', 'booking', 'jemput', 'antar']) => 'order',
            $this->containsAny($normalized, ['mesin', 'pengering', 'dryer', 'suhu dryer', 'panas', 'tumble dry', 'rusak dryer']) => 'mesin',
            $this->containsAny($normalized, ['alamat', 'lokasi', 'jam buka', 'jam operasional', 'buka', 'tutup', 'libur', 'dimana', 'posisi', 'patokan']) => 'lokasi',
            $this->containsAny($normalized, ['bayar', 'pembayaran', 'transfer', 'qris', 'cash', 'tunai', 'rekening', 'debit']) => 'pembayaran',
            $this->containsAny($normalized, ['komplain', 'keluhan', 'hilang', 'rusak', 'noda', 'luntur']) => 'keluhan',
            $this->containsAny($normalized, ['pewangi', 'parfum', 'pisah warna', 'khusus', 'permintaan khusus', 'aroma', 'alergi', 'lerak', 'deterjen']) => 'perawatan',
            default => 'lainnya',
        };
    }

    protected function resolveCategory(string $normalized, ?string $category, string $intent): string
    {
        if ($category !== null && $category !== '') {
            return $category;
        }

        return match ($intent) {
            'promo' => 'promo',
            'harga' => 'harga',
            'layanan' => 'layanan',
            'order' => 'order',
            'status' => 'status',
            'mesin' => 'mesin',
            'lokasi' => 'lokasi',
            'pembayaran' => 'pembayaran',
            'keluhan' => 'keluhan',
            'perawatan' => 'perawatan',
            default => $this->containsAny($normalized, ['laundry', 'cuci']) ? 'layanan' : 'lainnya',
        };
    }

    protected function resolveDeterministicIntentReply(string $intent): ?array
    {
        return match ($intent) {
            'lokasi' => [
                'answer' => $this->buildLocationSummary(),
                'category' => 'lokasi',
                'response_type' => 'local_summary',
            ],
            'pembayaran' => [
                'answer' => $this->buildPaymentSummary(),
                'category' => 'pembayaran',
                'response_type' => 'local_summary',
            ],
            'keluhan' => [
                'answer' => $this->buildComplaintGuidance(),
                'category' => 'keluhan',
                'response_type' => 'local_summary',
            ],
            'perawatan' => [
                'answer' => $this->buildCareSummary(),
                'category' => 'perawatan',
                'response_type' => 'local_summary',
            ],
            default => null,
        };
    }

    protected function logTiming(string $message, array $meta, array $payload, float $startedAt, array $timings): void
    {
        if (! config('laundryaku.chatbot_timing_log', true)) {
            return;
        }

        Log::debug('Chatbot timing', [
            'channel' => $meta['channel'] ?? 'api',
            'sender_hash' => isset($meta['sender']) ? hash_hmac('sha256', $meta['sender'], (string) config('app.key')) : null,
            'response_type' => $payload['response_type'] ?? null,
            'intent' => $payload['intent'] ?? null,
            'score' => $payload['score'] ?? null,
            'timings_ms' => $timings,
            'total_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);
    }

    protected function buildConfidentReply(string $message, string $intent, string $category, array $result): string
    {
        return app(CustomerAnswerService::class)->resolve(
            $category === 'pembayaran' ? 'payment' : ($result['response_key'] ?? null),
            $message,
            trim((string) ($result['answer'] ?? $this->buildGeneralHelpReply())),
        );
    }

    protected function buildLowConfidenceReply(
        string $normalized,
        string $intent,
        string $category,
        ?string $matchedQuestion,
        float $score,
    ): string {
        if ($intent === 'lokasi') {
            return $this->buildLocationSummary();
        }

        if ($intent === 'pembayaran') {
            return $this->buildPaymentSummary();
        }

        if ($intent === 'keluhan') {
            return $this->buildComplaintGuidance();
        }

        if ($intent === 'status') {
            return $this->buildStatusGuidance();
        }

        if ($intent === 'order') {
            return $this->buildOrderGuidanceWithPrompt($normalized);
        }

        if ($intent === 'mesin') {
            return $this->pickVariant([
                'Saya bantu arahkan agar informasinya lebih tepat. Anda ingin tahu mesin yang tersedia, estimasi selesai, atau kapasitas mesin saat ini?',
                'Pertanyaan Anda masih berkaitan dengan operasional laundry. Apakah yang ingin dicek ketersediaan mesin, antrean, atau estimasi proses cucian?',
            ], $normalized)."\n\n".$this->buildMachineSummary();
        }

        if (in_array($intent, ['harga', 'layanan', 'promo'], true)) {
            $lead = $this->pickVariant([
                'Saya bisa bantu, hanya saja saya butuh sedikit konteks tambahan agar jawabannya lebih presisi.',
                'Agar saya beri informasi yang paling relevan, saya perlu tahu detail layanan yang Anda maksud.',
                'Pertanyaannya masih cukup umum, jadi saya arahkan dulu ke pilihan yang paling sering ditanyakan pelanggan.',
            ], $normalized);

            $question = match ($intent) {
                'promo' => 'Anda ingin cek promo yang sedang aktif, syarat promo, atau promo yang cocok untuk order tertentu?',
                'layanan' => 'Anda ingin info layanan kiloan, express, setrika, sepatu, selimut, atau bed cover?',
                default => 'Anda ingin lihat harga kiloan reguler, express, satuan, atau biaya tambahan?',
            };

            $snapshot = $this->buildPriceSummary(limit: 4, includePromos: true, compact: false);

            return implode("\n\n", array_filter([$lead, $question, $snapshot]));
        }

        if ($score >= 0.12 && $matchedQuestion !== null && $matchedQuestion !== '') {
            return implode("\n\n", [
                'Saya menangkap pertanyaan Anda masih seputar Laundryaku, tetapi konteksnya belum cukup kuat untuk saya jawab langsung.',
                'Coba perjelas sedikit, misalnya layanan yang dimaksud, jenis cucian, atau kebutuhan Anda saat ini.',
                'Topik yang paling dekat dari pertanyaan Anda: '.$matchedQuestion,
            ]);
        }

        return $this->buildGeneralHelpReply();
    }

    protected function buildContextualInsight(string $intent, string $category): string
    {
        return match ($category) {
            'harga', 'layanan', 'promo' => $this->buildPriceSummary(limit: 3, includePromos: true, compact: false),
            'order' => $this->buildOrderSummary(),
            'status' => $this->buildStatusGuidance(),
            'mesin' => $this->buildMachineSummary(),
            'lokasi' => $this->buildLocationSummary(),
            'pembayaran' => $this->buildPaymentSummary(),
            'keluhan', 'perawatan' => $this->buildCareSummary(),
            default => match ($intent) {
                'harga', 'layanan', 'promo' => $this->buildPriceSummary(limit: 3, includePromos: true, compact: false),
                'order' => $this->buildOrderSummary(),
                'status' => $this->buildStatusGuidance(),
                'mesin' => $this->buildMachineSummary(),
                'lokasi' => $this->buildLocationSummary(),
                'pembayaran' => $this->buildPaymentSummary(),
                'keluhan', 'perawatan' => $this->buildCareSummary(),
                default => '',
            },
        };
    }

    protected function buildFollowUpSuggestion(string $intent, string $baseAnswer = ''): string
    {
        $normalizedAnswer = $this->normalizeMessage($baseAnswer);

        return match ($intent) {
            'harga', 'layanan', 'promo' => 'Jika ingin, saya bisa bantu pilihkan layanan yang paling cocok sesuai jenis cucian dan kebutuhan waktunya.',
            'order' => $this->containsAny($normalizedAnswer, ['datang langsung', 'outlet', 'lokasi'])
                ? ''
                : 'Untuk membuat order, silakan datang langsung ke outlet Laundryaku agar petugas bisa mendata cucian Anda dengan tepat.',
            'status' => $this->containsAny($normalizedAnswer, ['order id', 'nama pelanggan'])
                ? ''
                : 'Untuk pengecekan yang lebih spesifik, kirim Order ID atau nomor WhatsApp yang dipakai saat pendataan order.',
            'mesin' => 'Kalau perlu, saya juga bisa bantu jelaskan estimasi proses laundry reguler dan express.',
            'lokasi' => 'Jika Anda mau, saya juga bisa bantu info jam operasional dan langkah datang langsung ke outlet.',
            'pembayaran' => 'Kalau ingin, saya bisa bantu jelaskan juga kapan pembayaran dilakukan dan promo apa yang bisa dipakai.',
            'keluhan', 'perawatan' => 'Semakin lengkap detail yang Anda kirim, semakin cepat saya arahkan solusi yang tepat.',
            default => '',
        };
    }

    protected function buildEmptyPromptReply(): string
    {
        return 'Saya siap membantu informasi Laundryaku. Silakan kirim pertanyaan, misalnya: harga laundry kiloan, promo aktif, jam buka, status cucian, atau informasi mesin.';
    }

    protected function buildGeneralHelpReply(): string
    {
        return $this->pickVariant([
            'Saya fokus membantu kebutuhan Laundryaku. Anda bisa tanya soal harga, layanan, promo, estimasi selesai, pembayaran, status laundry, atau informasi mesin.',
            'Saya siap membantu informasi seputar Laundryaku. Jika Anda mau, saya bisa jelaskan tarif, layanan aktif, promo berjalan, jam operasional, atau status antrean.',
            'Agar saya bantu lebih tepat, silakan arahkan pertanyaannya ke topik laundry seperti harga, layanan, promo, status cucian, antrean, atau jam buka.',
        ], 'general-help');
    }

    protected function buildPriceSummary(int $limit = 3, bool $includePromos = true, bool $compact = false): string
    {
        $snapshot = $this->publicSummaryService()->getPriceSnapshot(
            serviceLimit: $limit,
            promoLimit: 2,
            additionalFeeLimit: 2,
        );

        $parts = [];

        if ($snapshot['services'] !== []) {
            $parts[] = $compact ? 'Layanan utama:' : 'Ringkasan harga layanan:';
            foreach ($snapshot['services'] as $service) {
                $parts[] = '- '.$service['name'].': '.$service['price_summary'];
            }
        }

        if ($includePromos && ($snapshot['promos'] !== [])) {
            $parts[] = 'Promo aktif:';
            foreach ($snapshot['promos'] as $promo) {
                $parts[] = '- '.$promo['name'].' ('.$promo['discount_percent'].'%, '.$promo['requirement_summary'].')';
            }
        }

        if (($snapshot['additional_fees'] !== []) && ! $compact) {
            $parts[] = 'Biaya tambahan yang sering dipakai:';
            foreach ($snapshot['additional_fees'] as $fee) {
                $parts[] = '- '.$fee['name'].': '.$fee['amount_summary'];
            }
        }

        return implode("\n", $parts);
    }

    protected function buildMachineSummary(): string
    {
        return 'Penggunaan mesin diatur petugas sesuai jenis bahan dan antrean. Untuk progres cucian Anda, kirim Order ID dari nomor WhatsApp yang tercatat pada order.';
    }

    protected function buildOrderSummary(): string
    {
        $snapshot = $this->publicSummaryService()->getOrderSnapshot();

        return implode("\n", [
            'Informasi order Laundryaku:',
            '- Order baru didata langsung di outlet oleh petugas.',
            '- Saat datang ke outlet, petugas akan menimbang cucian dan membuat Order ID.',
            '- Nomor WhatsApp pelanggan tetap bisa dicatat agar status order lebih mudah dicek.',
            '- Order yang sedang diproses saat ini: '.$snapshot['active'],
        ]);
    }

    protected function buildOrderGuidanceWithPrompt(string $normalized): string
    {
        $lead = $this->pickVariant([
            'Untuk pembuatan order baru, pelanggan perlu datang langsung ke outlet.',
            'Saat ini order baru didata langsung di outlet oleh petugas Laundryaku.',
            'Agar data cucian akurat dan terhindar dari order fiktif, order dibuat langsung di outlet.',
        ], $normalized);

        return implode("\n\n", [
            $lead,
            $this->buildOrderSummary(),
            'Jika Anda ingin membuat order, silakan datang langsung ke outlet Laundryaku. Bot ini tetap bisa membantu cek status, antrean, harga, dan informasi layanan.',
        ]);
    }

    protected function buildStatusGuidance(): string
    {
        return implode("\n", [
            'Untuk cek status laundry, kirim Order ID Anda.',
            'Jika Order ID belum ada, kirim nomor WhatsApp yang dipakai saat pendataan order di outlet.',
            'Jika satu nomor WhatsApp terhubung ke beberapa order, saya akan tampilkan ringkasan order terbarunya agar Anda bisa memilih data yang ingin dicek.',
        ]);
    }

    protected function buildLocationSummary(): string
    {
        $setting = OutletSetting::current();
        $parts = [
            'Informasi '.($setting->business_name ?: 'Laundryaku').':',
            '- Alamat: '.($setting->address ?: config('laundryaku.address')),
        ];

        if (! empty($setting->benchmark_location)) {
            $parts[] = '- Patokan: '.$setting->benchmark_location;
        }

        $parts[] = app(OutletOperatingHours::class)->reply($setting);
        $parts[] = '- Pembuatan order dilakukan langsung di outlet agar pendataan cucian lebih akurat.';

        return implode("\n", $parts);
    }

    protected function buildPaymentSummary(): string
    {
        return app(CustomerAnswerService::class)->resolve('payment', '', '');
    }

    protected function buildComplaintGuidance(): string
    {
        return implode("\n", [
            'Jika ada keluhan terkait hasil laundry, saya sarankan kirim detail berikut agar bisa ditindaklanjuti dengan cepat:',
            '- Order ID atau nama pelanggan',
            '- Jenis pakaian atau item',
            '- Keluhan yang dialami, misalnya noda belum hilang, pakaian rusak, atau item belum lengkap',
        ]);
    }

    protected function buildCareSummary(): string
    {
        return implode("\n", [
            'Kami juga bisa mencatat permintaan perawatan khusus, misalnya pisah warna, tambahan pewangi, atau perhatian untuk bahan tertentu.',
            'Saat order, tulis catatan khususnya agar admin bisa memasukkan instruksi tersebut ke proses laundry.',
        ]);
    }

    protected function isGreeting(string $normalized): bool
    {
        $phrases = [
            'halo',
            'hai',
            'hi',
            'pagi',
            'siang',
            'sore',
            'malam',
            'permisi',
            'assalamualaikum',
            'assalamu alaikum',
        ];

        return $this->matchesLooseSmallTalk($normalized, $phrases, 5);
    }

    protected function isThankYou(string $normalized): bool
    {
        $phrases = [
            'makasih',
            'terima kasih',
            'thanks',
            'thank you',
            'sip terima kasih',
        ];

        return $this->matchesLooseSmallTalk($normalized, $phrases, 7);
    }

    protected function isBotCheck(string $normalized): bool
    {
        $phrases = [
            'tes',
            'test',
            'bot aktif',
            'masih aktif',
            'bot nyala',
            'aktif',
        ];

        return $this->matchesLooseSmallTalk($normalized, $phrases, 3);
    }

    protected function isShortOrIncomplete(string $normalized): bool
    {
        $tokens = array_values(array_filter(explode(' ', $normalized)));

        if (count($tokens) <= 2) {
            return true;
        }

        return in_array($normalized, [
            'harga',
            'promo',
            'layanan',
            'mesin',
            'order',
            'status',
            'alamat',
            'jam buka',
            'pembayaran',
        ], true);
    }

    protected function containsAny(string $message, array $keywords): bool
    {
        return $this->matchesAnyPhrase($message, $keywords);
    }

    protected function matchesLooseSmallTalk(string $normalized, array $phrases, int $maxTokens): bool
    {
        if (in_array($normalized, $phrases, true)) {
            return true;
        }

        $tokens = $this->tokenize($normalized);

        if (count($tokens) > $maxTokens || $this->containsBusinessIntentKeywords($normalized)) {
            return false;
        }

        return $this->matchesAnyPhrase($normalized, $phrases);
    }

    protected function containsBusinessIntentKeywords(string $normalized): bool
    {
        return $this->containsAny($normalized, [
            'harga',
            'tarif',
            'biaya',
            'layanan',
            'promo',
            'diskon',
            'status',
            'order',
            'pesan',
            'booking',
            'mesin',
            'alamat',
            'lokasi',
            'jam buka',
            'tutup',
            'libur',
            'buka',
            'reguler',
            'express',
            'selimut',
            'setrika',
            'bayar',
            'pembayaran',
            'transfer',
            'qris',
            'keluhan',
            'komplain',
            'parfum',
            'pewangi',
            'pisah warna',
            'laundry',
            'cuci',
        ]);
    }

    protected function matchesAnyPhrase(string $normalized, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            $pattern = '/\b'.str_replace('\ ', '\s+', preg_quote($phrase, '/')).'\b/u';

            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }

    protected function tokenize(string $normalized): array
    {
        return array_values(array_filter(explode(' ', $normalized)));
    }

    protected function pickVariant(array $options, string $seed): string
    {
        return $options[abs(crc32($seed)) % count($options)];
    }

    protected function publicSummaryService(): LaundryPublicSummaryService
    {
        return $this->publicSummaryService ??= app(LaundryPublicSummaryService::class);
    }
}
