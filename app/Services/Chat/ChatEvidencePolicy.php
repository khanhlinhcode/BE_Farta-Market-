<?php

namespace App\Services\Chat;

use Illuminate\Support\Str;

final class ChatEvidencePolicy
{
    /**
     * This is deliberately a small, application-owned allow-list.  A retrieval
     * score is not evidence authority, and callers are not allowed to widen a
     * domain after the router has selected it.
     *
     * @var array<string, array{claim_type: string, allowed_source_ids: array<int, string>, allowed_authority: string, structured_source: ?string}>
     */
    private const DOMAINS = [
        'product_catalog' => ['claim_type' => 'current_product_detail', 'allowed_source_ids' => ['products', 'categories'], 'allowed_authority' => 'structured', 'structured_source' => 'products'],
        'product_price' => ['claim_type' => 'current_product_price', 'allowed_source_ids' => ['products'], 'allowed_authority' => 'structured', 'structured_source' => 'products'],
        'product_inventory' => ['claim_type' => 'current_product_inventory', 'allowed_source_ids' => ['products'], 'allowed_authority' => 'structured', 'structured_source' => 'products'],
        'product_inventory_and_ordering_contract' => ['claim_type' => 'cart_suggestion', 'allowed_source_ids' => ['products', 'ordering-contract'], 'allowed_authority' => 'structured', 'structured_source' => 'products'],
        'product_price_and_shipping_settings' => ['claim_type' => 'delivered_total', 'allowed_source_ids' => ['products', 'site-settings'], 'allowed_authority' => 'structured', 'structured_source' => 'products+site-settings'],
        'owned_order_data' => ['claim_type' => 'owned_order_read', 'allowed_source_ids' => ['owned-orders'], 'allowed_authority' => 'authorized_structured', 'structured_source' => 'owned-orders'],
        'owned_order_payment_status' => ['claim_type' => 'owned_payment_status', 'allowed_source_ids' => ['owned-orders'], 'allowed_authority' => 'authorized_structured', 'structured_source' => 'owned-orders'],
        'store_contact_settings' => ['claim_type' => 'current_contact_value', 'allowed_source_ids' => ['site-settings'], 'allowed_authority' => 'structured', 'structured_source' => 'site-settings'],
        'account' => ['claim_type' => 'account_guidance', 'allowed_source_ids' => ['account-guide-vi'], 'allowed_authority' => 'approved_knowledge', 'structured_source' => null],
        'orders' => ['claim_type' => 'order_guidance', 'allowed_source_ids' => ['order-guide-vi'], 'allowed_authority' => 'approved_knowledge', 'structured_source' => null],
        'payment' => ['claim_type' => 'payment_guidance', 'allowed_source_ids' => ['payment-guide-vi'], 'allowed_authority' => 'approved_knowledge', 'structured_source' => null],
        'ordering' => ['claim_type' => 'ordering_guidance', 'allowed_source_ids' => ['shopping-guide-vi'], 'allowed_authority' => 'approved_knowledge', 'structured_source' => null],
        'policy' => ['claim_type' => 'policy_overview', 'allowed_source_ids' => ['policy-index-vi'], 'allowed_authority' => 'approved_knowledge', 'structured_source' => null],
        'shipping' => ['claim_type' => 'current_shipping_value', 'allowed_source_ids' => ['site-settings'], 'allowed_authority' => 'structured', 'structured_source' => 'site-settings'],
        'contact' => ['claim_type' => 'current_contact_value', 'allowed_source_ids' => ['site-settings'], 'allowed_authority' => 'structured', 'structured_source' => 'site-settings'],
        'product_usage_suitability' => ['claim_type' => 'product_usage_suitability', 'allowed_source_ids' => [], 'allowed_authority' => 'none', 'structured_source' => null],
    ];

    /**
     * Approved general FAQ sources (topic `faq`). Policy-style questions the router recognises but that have no
     * dedicated guide (returns, shipping policy, privacy, storage, loyalty, certifications, ...) resolve to this
     * one domain, so they are answered from approved text instead of refused. Health and suitability claims
     * (`product_usage_suitability`) are deliberately not part of it.
     */
    private const FAQ_SOURCE_IDS = ['faq-food-safety-vi', 'faq-fresh-food-vi', 'faq-howto-vi', 'faq-privacy-vi', 'faq-products-vi', 'faq-promotions-vi', 'faq-returns-vi', 'faq-shipping-vi', 'faq-store-vi', 'faq-trouble-vi'];

    private const FAQ_TOPICS = ['faq', 'returns', 'returns_policy', 'refund_policy', 'opened_food_return_policy', 'packaging_return_policy', 'shipping_policy', 'delivery_sla', 'express_delivery_policy', 'cold_chain_policy', 'storage', 'privacy_policy', 'loyalty_policy', 'bulk_order_policy', 'price_match_policy', 'subscription_policy', 'food_safety_certification', 'organic_certification', 'traceability_policy', 'supplier_provenance', 'warranty_policy', 'fulfilment_compensation_policy'];

    public function domain(string $topic): ChatEvidenceDomain
    {
        if (in_array($topic, self::FAQ_TOPICS, true)) {
            return new ChatEvidenceDomain('faq', 'faq_guidance', self::FAQ_SOURCE_IDS, 'approved_knowledge', null);
        }

        $policy = self::DOMAINS[$topic] ?? [
            'claim_type' => 'unknown',
            'allowed_source_ids' => [],
            'allowed_authority' => 'none',
            'structured_source' => null,
        ];

        return new ChatEvidenceDomain(
            $topic,
            $policy['claim_type'],
            $policy['allowed_source_ids'],
            $policy['allowed_authority'],
            $policy['structured_source'],
        );
    }

    /**
     * A downstream caller may retain or narrow the route domain, but cannot
     * supply a broadened or hand-built replacement.  A mismatch deliberately
     * becomes an empty domain so the answer path fails closed.
     *
     * @param  ChatEvidenceDomain|array<string, mixed>|null  $requested
     */
    public function canonical(ChatEvidenceDomain|array|null $requested, ?string $topic = null): ChatEvidenceDomain
    {
        $requestedTopic = $requested instanceof ChatEvidenceDomain
            ? $requested->topic
            : (is_array($requested) && is_string($requested['topic'] ?? null)
                ? $requested['topic']
                : ($topic ?? 'unknown'));
        $canonical = $this->domain($requestedTopic);

        if ($requested === null) {
            return $canonical;
        }

        $candidate = $requested instanceof ChatEvidenceDomain ? $requested : ChatEvidenceDomain::fromArray($requested);

        return $this->sameDomain($candidate, $canonical)
            ? ($requested instanceof ChatEvidenceDomain ? $requested : $canonical)
            : $this->domain('unknown');
    }

    /** @param array<string, mixed> $chunk */
    public function eligible(array $chunk, ChatEvidenceDomain|array $domain): bool
    {
        $domain = $domain instanceof ChatEvidenceDomain ? $domain : ChatEvidenceDomain::fromArray($domain);
        $authority = $domain->allowedAuthority;
        $approvedKnowledge = $authority !== 'approved_knowledge'
            || (($chunk['owner'] ?? null) === 'Farta Market' && ($chunk['status'] ?? null) === 'published');

        return $approvedKnowledge
            && ($chunk['evidence_eligible'] ?? false) === true
            && ($chunk['topic'] ?? null) === $domain->topic
            && ($chunk['authority'] ?? null) === $authority
            && in_array($chunk['source_id'] ?? null, $domain->allowedSourceIds, true);
    }

    /**
     * Deterministic claim-to-section gate for approved guides. Domain and
     * source eligibility alone do not prove that a chunk answers the claim.
     *
     * @param  array<string, mixed>  $chunk
     */
    public function supportsClaim(string $question, array $chunk, ChatEvidenceDomain|array $domain): bool
    {
        $domain = $domain instanceof ChatEvidenceDomain ? $domain : ChatEvidenceDomain::fromArray($domain);
        if ($domain->allowedAuthority === 'structured') {
            return true;
        }
        if ($domain->allowedAuthority !== 'approved_knowledge') {
            return false;
        }

        $question = $this->normalize($question);
        $section = $this->normalize((string) ($chunk['section'] ?? ''));
        $requiredSection = match ($domain->topic) {
            'account' => match (true) {
                $this->has($question, ['quen mat khau', 'forgot password', 'forgotten password', 'reset password', 'account recovery']) => ['quen mat khau'],
                $this->has($question, ['khong thay mail', 'chua nhan email', 'chua nhan duoc email', 'chua nhan duoc mail', 'gui lai email', 'resend', 'did not receive']) => ['gui lai email xac minh'],
                $this->has($question, ['feature', 'chuc nang', 'require verified', 'yeu cau xac minh', 'chua xac minh']) => ['cac chuc nang yeu cau xac minh'],
                $this->has($question, ['khong can tai khoan', 'khong dang nhap', 'chua dang nhap', 'khach vang lai', 'guest']) => ['dat hang khi chua dang nhap'],
                default => ['dang ky va xac minh email'],
            },
            'orders' => match (true) {
                // "còn tự hủy được không khi đơn đang giao" mentions a status but asks about cancelling.
                $this->has($question, ['tu huy', 'huy don', 'huy duoc', 'cancel']) && ! $this->has($question, ['chatbot']) => ['dieu kien huy don'],
                $this->has($question, ['trang thai', 'status flow', 'statuses']) => ['cac trang thai don hang'],
                $this->has($question, ['huy', 'cancel']) && ! $this->has($question, ['chatbot']) => ['dieu kien huy don'],
                $this->has($question, ['chatbot']) => ['hoi chatbot ve don hang'],
                default => ['xem don hang'],
            },
            'payment' => match (true) {
                $this->has($question, ['het han', 'expired', 'expiry']) => ['yeu cau thanh toan het han'],
                $this->has($question, ['noi dung', 'dung so tien', 'reference', 'transfer content']) => ['noi dung va so tien chuyen khoan'],
                $this->has($question, ['who marks', 'ai danh dau', 'xac nhan', 'confirmed by']) => ['xac nhan thanh toan'],
                $this->has($question, ['hoa don', 'vat', 'invoice']) => ['hoa don vat'],
                $this->has($question, ['tra gop', 'installment']) => ['tra gop'],
                $this->has($question, ['the tin dung', 'the ngan hang', 'vi dien tu', 'momo', 'zalopay', 'visa', 'mastercard', 'thanh toan bang the']) => ['the va vi dien tu'],
                $this->has($question, ['phuong thuc', 'hinh thuc thanh toan', 'cach thanh toan', 'thanh toan gi', 'nhung cach']) => ['cac phuong thuc thanh toan'],
                $this->has($question, ['cod', 'khi nhan hang', 'tien mat', 'cash on delivery', 'pay cash', 'cash when', 'courier arrives']) => ['thanh toan khi nhan hang', 'cod'],
                default => ['thanh toan bang sepay'],
            },
            'ordering' => match (true) {
                $this->has($question, ['chatbot', 'through chat', 'qua chat', 'add an item', 'them hang', 'them san pham', 'add cart', 'confirm', 'de xuat']) => ['them san pham tu chatbot'],
                $this->has($question, ['coupon', 'ma giam']) => ['ma giam gia'],
                $this->has($question, ['truoc khi', 'before', 'checkout', 'recheck', 'kiem tra']) => ['kiem tra gio hang'],
                default => ['tim kiem san pham'],
            },
            'policy' => ['cac nhom thong tin da kiem chung'],
            default => [],
        };

        return $requiredSection === [] || collect($requiredSection)->contains(
            fn (string $candidate): bool => str_contains($section, $candidate)
        );
    }

    private function sameDomain(ChatEvidenceDomain $left, ChatEvidenceDomain $right): bool
    {
        return $left->sameAs($right);
    }

    /** @param array<int, string> $phrases */
    private function has(string $text, array $phrases): bool
    {
        return collect($phrases)->contains(
            fn (string $phrase): bool => preg_match('/(?:^|\s)'.preg_quote($phrase, '/').'(?=$|\s)/', $text) === 1
        );
    }

    private function normalize(string $value): string
    {
        return Str::of($value)->ascii()->lower()->replaceMatches('/[^a-z0-9\s]/', ' ')->squish()->toString();
    }
}
