<?php

namespace App\Support;

/**
 * Jeden dokument zasad ogólnych wczytany z resources/rules/*.md.
 */
final readonly class RulesDocument
{
    /**
     * @param array<int, array{level: int, id: string, title: string}> $toc
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $description,
        public int $order,
        public ?string $pdf,
        public string $html,
        public array $toc,
    ) {}
}
