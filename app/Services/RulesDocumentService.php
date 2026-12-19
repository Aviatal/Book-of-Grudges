<?php

namespace App\Services;

use App\Support\RulesDocument;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Node\Query;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * Wczytuje dokumenty zasad ogólnych z resources/rules/*.md i renderuje je do HTML.
 *
 * Poza standardowym Markdownem (z tabelami) obsługuje blok home rule:
 *
 *     ::: home-rule
 *     treść zasady domowej (Markdown)
 *     :::
 *
 * Blok jest wycinany przed parsowaniem, renderowany osobno i wstawiany z powrotem,
 * dzięki czemu może zawierać listy i tabele.
 */
class RulesDocumentService
{
    private const PLACEHOLDER = 'HOMERULEBLOCK';

    /** Katalog (lub plik w nim) z dokumentami zasad. */
    public function rulesPath(string $file = ''): string
    {
        return resource_path('rules' . ($file !== '' ? DIRECTORY_SEPARATOR . $file : ''));
    }

    /**
     * @return array<int, RulesDocument> posortowane wg `order`, potem tytułu
     */
    public function all(): array
    {
        $documents = array_map(
            fn (string $path) => $this->load($path),
            File::glob($this->rulesPath('*.md')) ?: [],
        );
        usort($documents, fn (RulesDocument $a, RulesDocument $b) => [$a->order, $a->title] <=> [$b->order, $b->title]);

        return $documents;
    }

    public function find(string $slug): ?RulesDocument
    {
        // slug trafia do ścieżki pliku, więc przepuszczamy tylko bezpieczny zestaw znaków
        if (! preg_match('/^[a-z0-9-]+$/', $slug)) {
            return null;
        }
        $path = $this->rulesPath($slug . '.md');

        return File::exists($path) ? $this->load($path) : null;
    }

    /** Ścieżka do PDF-a dokumentu albo null, gdy dokument go nie ma. */
    public function pdfPath(RulesDocument $document): ?string
    {
        if ($document->pdf === null || ! preg_match('/^[a-z0-9-]+\.pdf$/', $document->pdf)) {
            return null;
        }
        $path = $this->rulesPath('pdf' . DIRECTORY_SEPARATOR . $document->pdf);

        return File::exists($path) ? $path : null;
    }

    private function load(string $path): RulesDocument
    {
        $slug = pathinfo($path, PATHINFO_FILENAME);
        [$meta, $markdown] = $this->splitFrontMatter(File::get($path));
        [$html, $toc] = $this->render($markdown);

        return new RulesDocument(
            slug: $slug,
            title: $meta['title'] ?? Str::headline($slug),
            description: $meta['description'] ?? '',
            order: (int) ($meta['order'] ?? 100),
            pdf: $meta['pdf'] ?? null,
            html: $html,
            toc: $toc,
        );
    }

    /**
     * Prosty front matter `klucz: wartość` (bez zagnieżdżeń, tylko to, czego potrzebujemy).
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function splitFrontMatter(string $source): array
    {
        $source = str_replace("\r\n", "\n", $source);
        if (! preg_match('/\A---\n(.*?)\n---\n?(.*)\z/s', $source, $m)) {
            return [[], $source];
        }
        $meta = [];
        foreach (explode("\n", $m[1]) as $line) {
            if (preg_match('/^([a-z_]+):\s*(.*)$/', $line, $kv)) {
                $meta[$kv[1]] = trim($kv[2]);
            }
        }

        return [$meta, $m[2]];
    }

    /**
     * @return array{0: string, 1: array<int, array{level: int, id: string, title: string}>}
     */
    private function render(string $markdown): array
    {
        $blocks = [];
        $markdown = $this->extractHomeRuleBlocks($markdown, $blocks);

        $environment = new Environment(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());

        $document = (new MarkdownParser($environment))->parse($markdown);
        $toc = $this->assignHeadingIds($document);
        $html = (new HtmlRenderer($environment))->renderDocument($document)->getContent();

        foreach ($blocks as $i => $blockMarkdown) {
            $inner = $this->renderFragment($blockMarkdown, $environment);
            $html = str_replace(
                '<p>' . self::PLACEHOLDER . $i . '</p>',
                '<div class="home-rule"><span class="home-rule__badge">Home rule</span>'
                . '<div class="home-rule__body">' . $inner . '</div></div>',
                $html,
            );
        }

        return [$html, $toc];
    }

    /**
     * Wycina bloki `::: home-rule … :::` i zostawia w ich miejscu znaczniki do podmiany po renderze.
     *
     * @param array<int, string> $blocks wypełniane treścią wyciętych bloków
     */
    private function extractHomeRuleBlocks(string $markdown, array &$blocks): string
    {
        $out = [];
        $current = null;
        foreach (explode("\n", str_replace("\r\n", "\n", $markdown)) as $line) {
            if ($current === null && rtrim($line) === '::: home-rule') {
                $current = [];
            } elseif ($current !== null && rtrim($line) === ':::') {
                $blocks[] = implode("\n", $current);
                $out[] = '';
                $out[] = self::PLACEHOLDER . (count($blocks) - 1);
                $out[] = '';
                $current = null;
            } elseif ($current !== null) {
                $current[] = $line;
            } else {
                $out[] = $line;
            }
        }
        if ($current !== null) {
            throw new \RuntimeException('Niezamknięty blok "::: home-rule" w dokumencie zasad.');
        }

        return implode("\n", $out);
    }

    private function renderFragment(string $markdown, Environment $environment): string
    {
        $document = (new MarkdownParser($environment))->parse($markdown);

        return (new HtmlRenderer($environment))->renderDocument($document)->getContent();
    }

    /**
     * Nadaje nagłówkom stabilne id (do linków i spisu treści) i zwraca spis treści.
     *
     * @return array<int, array{level: int, id: string, title: string}>
     */
    private function assignHeadingIds(\League\CommonMark\Node\Block\Document $document): array
    {
        $toc = [];
        $used = [];
        foreach ((new Query())->where(Query::type(Heading::class))->findAll($document) as $heading) {
            /** @var Heading $heading */
            $title = StringContainerHelper::getChildText($heading);
            $base = Str::slug($title) ?: 'sekcja';
            $id = $base;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = $base . '-' . $n;
            }
            $used[$id] = true;
            $heading->data->set('attributes/id', $id);

            // h1 to tytuł dokumentu (jest już w nagłówku strony), spis obejmuje h2 i h3
            if ($heading->getLevel() >= 2 && $heading->getLevel() <= 3) {
                $toc[] = ['level' => $heading->getLevel(), 'id' => $id, 'title' => $title];
            }
        }

        return $toc;
    }
}
