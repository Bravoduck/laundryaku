<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatbotDebugApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_debug_endpoint_exposes_fastapi_similarity_metadata(): void
    {
        $this->actingAs(\App\Models\User::factory()->owner()->create());
        Http::fake([
            config('laundryaku.fastapi_url') => Http::response([
                'answer' => 'Bisa. Cuci sepatu putih tersedia.',
                'score' => 0.82,
                'matched_question' => 'Bisa cuci sepatu putih?',
                'category' => 'layanan',
                'is_confident' => true,
                'threshold' => 0.24,
                'data_count' => 85,
                'last_sync_at' => 1778850947.0,
                'last_sync_source' => 'laravel_push',
                'sync_age_seconds' => 12,
                'is_stale' => false,
                'preprocessed_message' => 'cuci sepatu putih bisa',
                'top_matches' => [
                    [
                        'question' => 'Bisa cuci sepatu putih?',
                        'category' => 'layanan',
                        'score' => 0.82,
                    ],
                ],
            ]),
        ]);

        $response = $this->postJson('/api/chatbot/debug', [
            'message' => 'Cuci sepatu putih bisa?',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('response_type', 'matched')
            ->assertJsonPath('matched_question', 'Bisa cuci sepatu putih?')
            ->assertJsonPath('similarity_debug.used_fastapi_similarity', true)
            ->assertJsonPath('similarity_debug.threshold', 0.24)
            ->assertJsonPath('similarity_debug.data_count', 85)
            ->assertJsonPath('similarity_debug.is_stale', false)
            ->assertJsonPath('similarity_debug.top_matches.0.question', 'Bisa cuci sepatu putih?');
    }

    public function test_debug_endpoint_marks_local_rule_responses_before_cosine(): void
    {
        $this->actingAs(\App\Models\User::factory()->owner()->create());
        $requests = [];
        Http::fake(function ($request) use (&$requests) {
            $requests[] = $request;

            return Http::response();
        });

        $response = $this->postJson('/api/chatbot/debug', [
            'message' => 'halo',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('response_type', 'small_talk')
            ->assertJsonPath('similarity_debug.used_fastapi_similarity', false)
            ->assertJsonPath('similarity_debug.resolution_path', 'small_talk');

        $this->assertFalse(
            collect($requests)->contains(
                fn ($request): bool => $request->url() === config('laundryaku.fastapi_url')
            )
        );
    }

    public function test_out_of_domain_result_keeps_actual_cosine_diagnostics(): void
    {
        $this->actingAs(\App\Models\User::factory()->owner()->create());
        Http::fake([
            config('laundryaku.fastapi_url') => Http::response([
                'score' => 0.6069, 'is_confident' => false, 'resolution_path' => 'out_of_domain',
                'preprocessed_message' => 'alamat mana', 'score_components' => ['word_cosine' => 0.6],
                'top_matches' => [['question' => 'Di mana alamat LaundryAku?', 'score' => 0.6069]],
            ]),
        ]);
        $this->postJson('/api/chatbot/debug', ['message' => 'pertanyaan asing'])
            ->assertOk()->assertJsonPath('response_type', 'out_of_domain')
            ->assertJsonPath('similarity_debug.used_fastapi_similarity', true)
            ->assertJsonPath('similarity_debug.resolution_path', 'out_of_domain')
            ->assertJsonPath('similarity_debug.top_matches.0.score', 0.6069);
    }
}
