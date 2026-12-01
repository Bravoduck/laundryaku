<?php

namespace App\Support;

/** Monetary FAQ text is routing metadata; amounts belong to the master tables. */
class KnowledgeBaseNominal
{
    public const SOURCES = [
        'prices' => 'Layanan & Harga',
        'fees' => 'Biaya Tambahan',
        'promos' => 'Promo',
    ];

    public const VALIDATION_MESSAGE = 'Nominal harga, biaya, dan diskon dikelola di data master. Pilih sumber Harga layanan aktif, Biaya tambahan aktif, atau Promo yang sedang berlaku; hapus nominal dari teks FAQ.';

    public static function usesDatabase(?string $source): bool
    {
        return isset(self::SOURCES[$source ?? '']);
    }

    public static function routingText(string $source): string
    {
        return 'Jawaban mengikuti data terbaru dari '.self::SOURCES[$source].'.';
    }

    public static function containsAmount(string $text): bool
    {
        // Keep ordinary policy quantities such as 3 kg and 24 jam valid.
        return (bool) preg_match('/(?:\b(?:rp\.?|idr)\s*\d|\d[\d.,]*\s*(?:rupiah|ribu|rb|persen|%)|\d[\d.,]*\s*\/\s*(?:kg|kilo|item|pasang)|\b(?:harga|tarif|biaya|diskon|potongan|mulai\s+dari)\s*(?:sebesar\s*|:|=)?\s*\d)/iu', $text);
    }
}
