<?php

namespace App\Services\Rag;

use Illuminate\Support\Collection;

class ChatAnswerVerifier
{
    public function verify(array $candidate, array $retrieval, Collection $liveProducts): array
    {
        $reply = trim((string) ($candidate['reply'] ?? ''));
        if ($reply === '' || mb_strlen($reply) > 1200) {
            return $this->failure('empty_or_overlong_reply');
        }

        $chunks = collect($retrieval['chunks'] ?? []);
        $allowedIds = $chunks->pluck('chunk_id')->all();
        $citations = is_array($candidate['citations'] ?? null) ? $candidate['citations'] : [];
        foreach ($citations as $citation) {
            if (! is_array($citation) || ! in_array($citation['source_id'] ?? null, $chunks->pluck('source_id')->all(), true)) {
                return $this->failure('invalid_citation');
            }
        }

        $action = is_array($candidate['action'] ?? null) ? $candidate['action'] : ['type' => 'none'];
        if (($action['type'] ?? 'none') === 'add_to_cart') {
            $product = $liveProducts->first(fn ($item) => (int) $item->id === (int) ($action['product_id'] ?? 0));
            $quantity = $action['quantity'] ?? null;
            if (! $product || ! $product->is_active || ! is_int($quantity) || $quantity < 1 || $quantity > (int) $product->inventory) {
                return $this->failure('invalid_live_product_action');
            }
        } elseif (($action['type'] ?? 'none') !== 'none') {
            return $this->failure('unsupported_action');
        }

        return [
            'valid' => true,
            'reply' => $reply,
            'answer_status' => $candidate['answer_status'] ?? ($citations === [] ? 'generated' : 'verified'),
            'citations' => $citations,
            'action' => $action,
        ];
    }

    private function failure(string $reason): array
    {
        return [
            'valid' => false,
            'reason' => $reason,
            'reply' => 'Farta Market chưa có đủ thông tin để trả lời chính xác câu hỏi này.',
            'answer_status' => 'fallback',
            'citations' => [],
            'action' => ['type' => 'none'],
        ];
    }
}
