<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\KnowledgeArticle;
use App\Models\User;
use Database\Seeders\KnowledgeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'appcare_test') {
            $this->fail('Tests require appcare_test.');
        }
    }

    public function test_demo_articles_are_reproducible_and_manual_articles_are_preserved(): void
    {
        $support = User::factory()->create([
            'email' => 'support1@example.test',
            'role' => 'support',
        ]);
        $reporter = User::factory()->create(['role' => 'reporter']);
        foreach ([
            'Database Connection',
            'API Integration',
            'Authentication',
            'Data Synchronization',
            'Application Performance',
            'Application Error',
        ] as $name) {
            Category::create(['name' => $name]);
        }

        $sameTitleManual = KnowledgeArticle::create([
            'created_by' => $support->id,
            'title' => 'Login gagal setelah reset kata sandi',
            'problem' => 'Manual content must remain',
            'solution' => 'Manual solution must remain',
        ]);
        $otherManual = KnowledgeArticle::create([
            'created_by' => $reporter->id,
            'title' => 'Manual troubleshooting note',
            'problem' => 'Manual problem',
            'solution' => 'Manual solution',
        ]);
        $legacyDemo = KnowledgeArticle::create([
            'created_by' => $support->id,
            'category_id' => Category::where('name', 'API Integration')->value('id'),
            'title' => 'Email notifikasi tiket masuk terlambat',
            'problem' => 'Tiket sudah tercatat di aplikasi, tetapi email pemberitahuan belum diterima beberapa menit kemudian.',
            'solution' => "Pemeriksaan:\n1. Pastikan tiket benar-benar tersimpan dan alamat penerima pada akun demo sesuai.\n2. Periksa antrean pengiriman dan log integrasi email pada lingkungan demo tanpa membuka isi pesan pribadi.\n\nSolusi:\n1. Jika antrean tertunda, lanjutkan pemrosesan melalui prosedur operasional yang berlaku.\n2. Pantau pengiriman ulang dan eskalasi bila kegagalan berulang. Jangan membuat tiket duplikat hanya untuk memicu email.",
        ]);

        $this->seed(KnowledgeDemoSeeder::class);
        $this->seed(KnowledgeDemoSeeder::class);

        $this->assertDatabaseCount('knowledge_articles', 10);
        $this->assertSame('Manual content must remain', $sameTitleManual->refresh()->problem);
        $this->assertSame('Manual solution must remain', $sameTitleManual->solution);
        $this->assertNull($sameTitleManual->checks);
        $this->assertNull($sameTitleManual->category_id);
        $this->assertSame('Manual problem', $otherManual->refresh()->problem);
        $this->assertSame(9, KnowledgeArticle::where('created_by', $support->id)->count());
        $this->assertSame($legacyDemo->id, $legacyDemo->refresh()->id);
        $this->assertStringStartsWith('1. Pastikan tiket', $legacyDemo->checks);
        $this->assertStringStartsWith('1. Jika antrean', $legacyDemo->solution);
        $this->assertStringNotContainsString('Pemeriksaan:', $legacyDemo->solution);
        $this->assertSame(0, KnowledgeArticle::where('created_by', $support->id)->whereNotNull('ticket_id')->count());

        $response = $this->actingAs($support)->getJson('/api/knowledge-articles')->assertOk();
        $response->assertJsonPath('data.total', 10);
        $articles = collect($response->json('data.data'))->keyBy('title');
        $this->assertSame('Manual content must remain', $articles['Login gagal setelah reset kata sandi']['problem']);
        $this->assertSame('API Integration', $articles['Email notifikasi tiket masuk terlambat']['category']['name']);
        $this->assertStringContainsString('Periksa antrean', $articles['Email notifikasi tiket masuk terlambat']['checks']);
        $this->assertStringNotContainsString('Pemeriksaan:', $articles['Email notifikasi tiket masuk terlambat']['solution']);
    }
}
