<?php

namespace App\Services\Rag;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class KnowledgeCorpus
{
    public function __construct(private readonly string $directory) {}

    public function version(): string
    {
        $hashes = [];
        foreach ($this->files() as $file) {
            $hashes[$file->getPathname()] = hash_file('sha256', $file->getPathname());
        }
        ksort($hashes);
        return hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR));
    }

    public function chunks(): iterable
    {
        foreach ($this->files() as $file) {
            $sourceId = pathinfo($file->getFilename(), PATHINFO_FILENAME);
            $content = trim((string) file_get_contents($file->getPathname()));
            if ($content === '') {
                continue;
            }

            $title = trim((string) strtok($content, "\n"));
            $sections = preg_split('/(?=^##\s+)/m', $content, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($sections as $index => $sectionText) {
                $sectionText = trim($sectionText);
                if ($sectionText === '') {
                    continue;
                }
                $sectionTitle = trim((string) strtok($sectionText, "\n"));
                $section = strtolower(trim(preg_replace('/^##\s*/', '', $sectionTitle)));
                $language = preg_match('/\b(the|and|with|payment|checkout)\b/i', $sectionText) ? 'en' : 'vi';
                $chunkId = $sourceId.'-'.$index.'-'.substr(hash('sha256', $sectionText), 0, 12);

                yield [
                    'chunk_id' => $chunkId,
                    'source_id' => $sourceId,
                    'title' => $title,
                    'section' => $section,
                    'language' => $language,
                    'content' => $sectionText,
                    'allowed_intents' => $this->intents($section),
                    'priority' => $this->priority($section),
                    'content_hash' => hash('sha256', $sectionText),
                    'version' => $this->version(),
                ];
            }
        }
    }

    private function files(): array
    {
        if (! is_dir($this->directory)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->directory));
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'md') {
                $files[] = $file;
            }
        }
        usort($files, fn (SplFileInfo $left, SplFileInfo $right) => $left->getPathname() <=> $right->getPathname());
        return $files;
    }

    private function intents(string $section): array
    {
        return match (true) {
            str_contains($section, 'payment') => ['payment', 'checkout', 'faq'],
            str_contains($section, 'checkout') => ['checkout', 'faq'],
            str_contains($section, 'assistant'), str_contains($section, 'scope') => ['chat', 'unsupported'],
            default => ['faq'],
        };
    }

    private function priority(string $section): int
    {
        return str_contains($section, 'payment') || str_contains($section, 'checkout') ? 100 : 50;
    }
}
