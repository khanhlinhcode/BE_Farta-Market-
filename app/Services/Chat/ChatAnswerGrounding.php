<?php

namespace App\Services\Chat;

/**
 * Last check on the text the customer is about to read, without trusting any model: each sentence must be
 * made mostly of words the sources use, and no number may be new.
 *
 * simplified: word overlap, not meaning. It catches invented content, not a wrong statement built from the
 * source's own words (the LLM verifier covers that). Vietnamese only: an English answer over Vietnamese
 * sources shares no words, so only its numbers are checked.
 */
final class ChatAnswerGrounding
{
    /** Share of a sentence's meaningful words that the sources must contain. */
    private const MIN_SHARE = 0.5;

    /** Shorter sentences are greetings and courtesies, which cannot carry a claim worth blocking. */
    private const MIN_WORDS = 4;

    private const FILLER = [
        'bạn', 'mình', 'nhé', 'nha', 'ạ', 'dạ', 'vâng', 'chào', 'cảm', 'ơn', 'hiểu', 'lo', 'lắng', 'tiếc', 'xin', 'lỗi', 'vui', 'lòng',
        'có', 'thể', 'là', 'và', 'hoặc', 'hay', 'thì', 'mà', 'của', 'cho', 'với', 'để', 'khi', 'nếu', 'như', 'nên', 'cần', 'hãy',
        'được', 'bị', 'sẽ', 'đã', 'đang', 'cũng', 'còn', 'chỉ', 'rất', 'này', 'đó', 'đây', 'các', 'những', 'một', 'về', 'ở', 'tại',
        'từ', 'đến', 'trong', 'ra', 'vào', 'lại', 'sau', 'trước', 'bằng', 'cách', 'theo', 'do', 'vì', 'rằng', 'thêm', 'đừng', 'giúp',
        // The next step the prompt asks for ("contact the shop, check the product page").
        'liên', 'hệ', 'shop', 'cửa', 'hàng', 'xem', 'trang', 'sản', 'phẩm', 'biết', 'hỏi', 'thông', 'tin', 'chưa',
    ];

    /** @param array<int, array<string, mixed>> $chunks */
    public function isGrounded(string $answer, array $chunks, bool $english = false): bool
    {
        $source = implode(' ', array_map(
            fn (array $chunk): string => ($chunk['title'] ?? '').' '.($chunk['section'] ?? '').' '.($chunk['content'] ?? ''),
            $chunks,
        ));
        if (array_diff($this->numbers($answer), $this->numbers($source)) !== []) {
            return false;
        }
        if ($english) {
            return true;
        }
        $known = array_flip($this->words($source));
        foreach (preg_split('/(?<=[.!?])\s+|\n+/u', $answer) ?: [] as $sentence) {
            $words = array_values(array_diff($this->words($sentence), self::FILLER));
            if (count($words) < self::MIN_WORDS) {
                continue;
            }
            $found = count(array_filter($words, fn (string $word): bool => isset($known[$word])));
            if ($found / count($words) < self::MIN_SHARE) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, string> */
    private function words(string $text): array
    {
        $text = mb_strtolower(\Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text);

        return preg_split('/[^\p{L}\p{M}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @return array<int, string> */
    private function numbers(string $text): array
    {
        // "20.000đ", "20,000" and "20000" are the same number; list markers such as "1." are not facts.
        $text = preg_replace(['/^\s*\d{1,2}[.)]\s/mu', '/(?<=\d)[.,](?=\d{3})/'], '', $text) ?? $text;
        preg_match_all('/\d+/', $text, $matches);

        return array_values(array_unique($matches[0]));
    }
}
