<?php

namespace App\Services\Chat;

use App\Models\Category;
use App\Models\ChatKnowledgeChunk;
use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Decides whether a free-form question is about the shop at all, from the shop's own approved vocabulary.
 *
 * Accents matter: "mưa" (rain) must not match "mua" (buy). A question typed without any accent is matched
 * against the accent-free vocabulary instead. The result is a relevance signal only; it never supplies evidence.
 */
final class ChatScopeGate
{
    public const IN = 'in';

    /** The shop's own words are present but the approved documents do not cover the question. */
    public const NEAR = 'near';

    /** None of the question's meaningful words belong to the shop. */
    public const OUT = 'out';

    /** Share (idf weighted) of the question's meaningful words that appear anywhere in the shop vocabulary. */
    private const DOMAIN_MIN = 0.34;

    /** Share (idf weighted) of the question's meaningful words that one approved chunk covers. */
    private const COVERAGE_MIN = 0.55;

    /** Words that carry no topic. Everything else is weighed by how rare it is in the shop's documents. */
    private const STOP = [
        'có', 'không', 'là', 'gì', 'nào', 'thế', 'sao', 'bao', 'nhiêu', 'cho', 'mình', 'tôi', 'bạn', 'em', 'anh', 'chị', 'ạ', 'nhé',
        'với', 'và', 'của', 'được', 'bị', 'thì', 'mà', 'này', 'đó', 'ở', 'đâu', 'khi', 'nên', 'cần', 'muốn', 'hỏi', 'giúp', 'biết',
        'làm', 'xin', 'vậy', 'rồi', 'đã', 'đang', 'sẽ', 'hay', 'hoặc', 'rất', 'quá', 'lắm', 'những', 'các', 'một', 'hai', 'cái', 'mấy',
        'hôm', 'nay', 'ngày', 'mai', 'lúc', 'bây', 'giờ', 'tuần', 'như', 'nếu', 'để', 'từ', 'đến', 'trong', 'ra', 'vào', 'lại',
        'ơi', 'à', 'ừ', 'cũng', 'còn', 'chỉ', 'thêm', 'xem', 'cách', 'bằng', 'tại', 'sau', 'trước', 'về', 'khác',
        'shop', 'cửa', 'hàng', 'farta', 'market', 'the', 'is', 'are', 'a', 'an', 'of', 'to', 'do', 'does', 'you', 'i', 'my', 'me', 'how', 'what', 'can',
    ];

    /** @var array<int, string>|null raw text of every published chunk */
    private ?array $texts = null;

    /** @var array<string, array{corpus: array<int, array<string, true>>, idf: array<string, float>}> keyed by accented|plain */
    private array $index = [];

    /**
     * @return array{terms: array<int, string>, domain: float, coverage: float}
     */
    public function signals(string $message): array
    {
        $accented = $this->hasAccents($message);
        ['corpus' => $corpus, 'idf' => $idf] = $this->index($accented);
        $stop = $accented ? self::STOP : array_map(fn (string $word): string => Str::of($word)->ascii()->toString(), self::STOP);
        $terms = array_values(array_diff($this->words($message, $accented), $stop));
        // A word the shop's documents never use is the strongest sign the question is about something else.
        $unknown = log(count($corpus) + 1);
        $total = 0.0;
        $known = 0.0;
        $perChunk = [];
        foreach ($terms as $term) {
            $weight = $idf[$term] ?? $unknown;
            $total += $weight;
            if (isset($idf[$term])) {
                $known += $weight;
            }
            foreach ($corpus as $index => $words) {
                if (isset($words[$term])) {
                    $perChunk[$index] = ($perChunk[$index] ?? 0.0) + $weight;
                }
            }
        }

        return [
            'terms' => $terms,
            'domain' => $total > 0 ? $known / $total : 0.0,
            'coverage' => $total > 0 && $perChunk !== [] ? max($perChunk) / $total : 0.0,
        ];
    }

    public function __construct(private readonly ChatKnowledgeRetriever $retriever) {}

    public function enabled(): bool
    {
        return (bool) config('services.ai_chat.scope_gate_enabled', true);
    }

    /**
     * OUT: none of the question's words belong to the shop. NEAR: the shop's words are there but the approved
     * documents do not cover it. IN: answerable. The semantic score decides the clear cases and the shop
     * vocabulary breaks the tie in between; without the vector index every question is IN (today's behaviour).
     */
    public function verdict(string $message): string
    {
        $dense = $this->retriever->probe($message)['dense_top'];
        // simplified: without the vector index the vocabulary alone misjudges paraphrases, so fail open as before.
        if ($dense === null || $dense >= (float) config('services.ai_chat.scope_dense_accept', 0.865)) {
            return self::IN;
        }
        // Every labelled answerable question scores at least 0.846, so nothing this far below is close to an approved chunk.
        if ($dense < (float) config('services.ai_chat.scope_dense_out', 0.83)) {
            return self::OUT;
        }
        $signals = $this->signals($message);
        if ($signals['terms'] === []) {
            return self::IN;
        }
        $grayZone = $dense >= (float) config('services.ai_chat.scope_dense_reject', 0.846);
        // Above the reject score the semantic match is too close to call the question unrelated, whatever its words.
        if (! $grayZone && $signals['domain'] < self::DOMAIN_MIN) {
            return self::OUT;
        }

        return $grayZone && $signals['domain'] >= 0.5 && $signals['coverage'] >= self::COVERAGE_MIN ? self::IN : self::NEAR;
    }

    /** @return array{reply: string, action: array{type: string}, source: string, code: string} */
    public function reply(string $verdict, bool $english): array
    {
        $out = $verdict === self::OUT;

        return [
            'reply' => match (true) {
                $out && $english => 'I can only help with questions about Farta Market and its products, so I cannot answer this one. You can ask me about products, prices, orders, payment, shipping or store policies.',
                $out => 'Mình chỉ hỗ trợ các câu hỏi về Farta Market và sản phẩm của cửa hàng nên chưa thể trả lời câu hỏi này. Bạn có thể hỏi mình về sản phẩm, giá, đơn hàng, thanh toán, giao hàng hoặc chính sách của cửa hàng nhé.',
                $english => 'Farta Market has no approved information on this yet, so I would rather not guess. You can ask me about products, prices, stock, orders, payment, shipping or store policies.',
                default => 'Hiện Farta Market chưa có thông tin được duyệt về nội dung này nên mình không muốn trả lời sai. Bạn có thể hỏi mình về sản phẩm, giá, tồn kho, đơn hàng, thanh toán, giao hàng hoặc chính sách của cửa hàng nhé.',
            },
            'action' => ['type' => 'none'],
            'source' => 'scope-gate',
            'code' => $out ? 'OUT_OF_SCOPE' : 'NO_APPROVED_INFORMATION',
        ];
    }

    /** @return array{corpus: array<int, array<string, true>>, idf: array<string, float>} */
    private function index(bool $accented): array
    {
        $key = $accented ? 'accented' : 'plain';
        if (isset($this->index[$key])) {
            return $this->index[$key];
        }
        $this->texts ??= ChatKnowledgeChunk::query()->with('document:id,title,status,owner')
            ->whereHas('document', fn ($query) => $query->where('status', 'published')->where('owner', 'Farta Market'))
            ->limit(1000)->get()
            ->map(fn (ChatKnowledgeChunk $chunk): string => $chunk->document->title.' '.$chunk->section.' '.($chunk->retrieval_text ?: $chunk->content))
            ->merge(Product::query()->where('is_active', true)->limit(1000)->pluck('name'))
            ->merge(Category::query()->limit(200)->pluck('name'))
            ->map(fn ($text): string => (string) $text)
            ->all();
        $corpus = array_map(fn (string $text): array => array_fill_keys($this->words($text, $accented), true), $this->texts);
        $frequency = [];
        foreach ($corpus as $words) {
            foreach (array_keys($words) as $word) {
                $frequency[$word] = ($frequency[$word] ?? 0) + 1;
            }
        }
        $count = count($corpus);
        $idf = array_map(fn (int $docs): float => log(($count + 1) / ($docs + 0.5)), $frequency);

        return $this->index[$key] = ['corpus' => $corpus, 'idf' => $idf];
    }

    /** @return array<int, string> */
    private function words(string $text, bool $accented): array
    {
        $text = Str::lower($text);
        if (! $accented) {
            $text = Str::of($text)->ascii()->toString();
        }
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) >= 2)));
    }

    private function hasAccents(string $text): bool
    {
        return preg_match('/[àáảãạăằắẳẵặâầấẩẫậèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ]/u', Str::lower($text)) === 1;
    }
}
