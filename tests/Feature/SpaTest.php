<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SpaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // 画面側のファイルをビルドしていなくても、テストできるようにする
        $this->withoutVite();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pageUrls(): array
    {
        return [
            'トップ' => ['/'],
            '1 階層の URL' => ['/reservation'],
            '2 階層の URL' => ['/admin/reservations'],
        ];
    }

    #[DataProvider('pageUrls')]
    public function test_page_urls_return_the_vue_entry_page(string $url): void
    {
        $this->get($url)
            ->assertOk()
            ->assertViewIs('app');
    }

    public function test_unknown_api_url_returns_json_404(): void
    {
        $this->get('/api/unknown')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_missing_build_file_returns_404(): void
    {
        $this->get('/build/assets/missing.js')->assertNotFound();
    }

    public function test_health_check_is_not_replaced_by_the_vue_entry_page(): void
    {
        $this->get('/up')->assertOk()->assertDontSee('id="app"', false);
    }
}
