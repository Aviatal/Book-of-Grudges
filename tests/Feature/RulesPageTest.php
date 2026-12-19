<?php

namespace Tests\Feature;

use App\Services\RulesDocumentService;
use Tests\TestCase;

class RulesPageTest extends TestCase
{
    public function test_index_is_public_and_lists_documents(): void
    {
        $this->get(route('rules.index'))
            ->assertOk()
            ->assertSee('Zasady ogólne')
            ->assertSee('Księga Wojownika')
            ->assertSee('Księga Cyrulika');
    }

    public function test_document_renders_home_rule_blocks_tables_and_toc(): void
    {
        $this->get(route('rules.show', 'ksiega-cyrulika'))
            ->assertOk()
            ->assertSee('class="home-rule"', false)
            ->assertSee('<table>', false)
            ->assertSee('href="#1-stany-zdrowia-i-leczenie-naturalne"', false)
            ->assertDontSee('::: home-rule')
            ->assertDontSee('HOMERULEBLOCK');
    }

    public function test_unknown_or_malformed_slug_returns_404(): void
    {
        $this->get(route('rules.show', 'nie-ma-takiego'))->assertNotFound();
        $this->get('/zasady-ogolne/..%2F..%2F.env')->assertNotFound();
        $this->get(route('rules.pdf', 'nie-ma-takiego'))->assertNotFound();
    }

    public function test_pdf_is_downloadable(): void
    {
        $this->get(route('rules.pdf', 'ksiega-wojownika'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_every_document_renders_without_leftover_markers(): void
    {
        $documents = app(RulesDocumentService::class)->all();

        $this->assertCount(2, $documents);
        foreach ($documents as $document) {
            $this->assertStringNotContainsString('HOMERULEBLOCK', $document->html);
            $this->assertStringNotContainsString(':::', $document->html);
            $this->assertNotEmpty($document->toc);
        }
    }
}
