<?php

namespace App\Console\Commands;

use App\Services\Rag\KnowledgeCorpus;
use Illuminate\Console\Command;

class IndexKnowledge extends Command
{
    protected $signature = 'rag:index {--source=docs/ai} {--dry-run}';

    protected $description = 'Validate and index the versioned assistant knowledge corpus';

    public function handle(KnowledgeCorpus $corpus): int
    {
        $chunks = iterator_to_array($corpus->chunks());
        if ($chunks === []) {
            $this->error('Knowledge corpus is empty.');
            return self::FAILURE;
        }

        $this->info('Corpus version: '.$corpus->version());
        $this->info('Chunks: '.count($chunks));
        if ($this->option('dry-run')) {
            $this->comment('Dry run: no vector service was called.');
        }

        return self::SUCCESS;
    }
}
