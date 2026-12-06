# Chat retrieval gate: plan and resume notes

Status file for the work that makes the Farta chatbot answer free-form questions from the approved knowledge
base accurately, and say "no information" for anything else. Update the checkboxes as phases land so a new
session can resume from the first unchecked item.

## Problem (measured on staging, 2026-12-06)

16 free-form questions outside the router's keyword routes: about 6 were answered correctly. Failures:

- Other routes win before the FAQ search runs (product search, cart, capability guard, site settings). The FAQ
  search only runs when the router returns "clarification".
- Unrelated questions are answered from the FAQ with `verified` ("Ngày mai có mưa không" returned the bulk-order
  policy) or from the catalog ("chi nhánh Hà Nội" returned a Hamburger).
- `ChatVectorSearch::search()` returns chunk ids only, so the dense score is thrown away and cannot be gated.
  The only FAQ gate is a sparse (keyword) score of at least 8.

## Measurements that drive the design

Embedding model: `intfloat/multilingual-e5-small` (the only free multilingual model on Qdrant Cloud
Inference; it adds the `query:` / `passage:` prefixes itself). Dense top-1 cosine on 30 labelled questions:

| Group | Top-1 cosine |
|---|---|
| 18 in scope | 0.851 - 0.913 |
| 12 out of scope | 0.787 - 0.847 |

The margin is about 0.004, so one dense threshold is not enough. The correct chunk is rank 1 in about 12/18 and
in the top 3 in about 16/18. Qdrant advises against a `score_threshold` on fused (RRF) scores: gate on the
dense score, calibrated on labelled queries.

## Decisions

- Keep the embedding model. Changing it means an external provider, a full reindex and cost, with no head-to-head
  evidence for Vietnamese FAQ text.
- Gate = dense top-1 score + sparse (keyword) overlap, thresholds chosen by grid search on the labelled dataset
  (`chat:knowledge:calibrate`), never by hand.
- An LLM yes/no relevance judge for the gray zone is added only if calibration still shows overlap after the two
  signals are combined (do not build it speculatively).
- The capability guard stays untouched except for narrow "report, not command" patterns.
- Ship behaviour changes behind `AI_RETRIEVAL_GATE_ENABLED` (default off) until the staging benchmark passes.

## Scope policy (owner requirement, 2026-12-07)

The bot answers only questions about the shop or topics tied to the shop's products and services. Everything
else gets a short polite refusal, never an answer from general knowledge and never a nearest-FAQ guess.

- In scope: shop policies and guides (the approved documents), products, prices, stock, cart, orders, account,
  payment, shipping, food storage and safety tied to what the shop sells.
- Out of scope, `offtopic` (weather, news, maths, coding, sport, finance): refuse and redirect, e.g. "Mình chỉ
  hỗ trợ các câu hỏi về Farta Market và sản phẩm của cửa hàng. Bạn muốn hỏi về sản phẩm, đơn hàng hay chính
  sách nào?"
- Out of scope, `near_domain` (recipes, diets, other branches, products the shop does not sell): say the shop
  has no approved information on it, do not invent, and offer a product search or the closest real topic.
- The gate (P3) and the second opinion (P4) must produce exactly these two replies. Keep the wording in one
  place so it can be edited without touching the logic.

## Findings while building P1

- Three published documents are not reachable by any evidence domain: `account-profile-vi` (the `account`
  domain only allows `account-guide-vi`), `reviews-wishlist-vi` (`ordering` only allows `shopping-guide-vi`)
  and `food-storage-vi` (topic `policy`, which only allows `policy-index-vi`). `probe()` marks them
  `reachable: false` and `calibrate` prints `(UNREACHABLE)`. Decide with the owner whether to publish them under
  the right domain (also needs their section gate in `ChatEvidencePolicy::supportsClaim`) or retire them.
- Design consequence for P3/P4: the dense nearest chunk is a good semantic router for questions the keywords
  miss. Take the topic of the top chunk (`probe()['hits'][0]['topic']`), then run the normal domain retrieval for
  that topic so the immutable evidence domains and section gates still apply. The gate decides whether to try at
  all; the domain decides what may be cited.

## Dataset

`resources/chat/evaluation/retrieval-gate-dataset.json`, 100 cases (shipped in the image so staging can run it):

- 65 `in`: answerable from approved documents; `expect` lists the acceptable `source_id`s.
- 15 `out` / `offtopic`: unrelated to the shop.
- 10 `out` / `near_domain`: shop or food related but not in the documents.
- 10 `other`: owned by another handler (cart, price, stock, contact, greeting); the gate must not claim them.

Rules for editing it: never copy a section heading verbatim (paraphrase), keep ids unique, and every `expect`
source must exist in `resources/chat/knowledge`. `tests/Feature/ChatRetrievalGateDatasetTest.php` enforces this.

## Phases

- [x] P0 Plan, 100-case dataset, dataset validation test.
- [x] P1 `ChatVectorSearch::searchScored()` returns `[id, score]` (`search()` unchanged);
      `ChatKnowledgeRetriever::probe()` scores a question against every published chunk (dense cosine, keyword
      overlap, `reachable` flag) and is never evidence; `ChatGateCalibration` holds the threshold maths;
      `php artisan chat:knowledge:calibrate [--json]` runs the dataset against the real index and prints
      per-case scores, rank-1 / top-3 source accuracy and the suggested thresholds. No behaviour change.
- [x] P2 (calibrated 2026-12-07 on staging, 100 cases) Deploy P1, run `northflank exec ... php artisan chat:knowledge:calibrate` on staging, paste the report
      into `docs/chat-retrieval-gate-calibration.md`, choose thresholds.
- [x] P3 (superseded by `ChatScopeGate`, see below; no separate FAQ relevance gate built) `ChatRelevanceGate` + config (`AI_RETRIEVAL_GATE_ENABLED`, `AI_RETRIEVAL_GATE_DENSE_MIN`,
      `AI_RETRIEVAL_GATE_SPARSE_MIN`, strict variants for second opinion), used by the FAQ retrieval path. Tests
      with fake scores; with dense unavailable it must behave exactly like today (sparse >= 8).
- [x] P4 (covered by the scope gate wired at the weak paths in `ChatController`) Second opinion for weak routes in `ChatController`: product search with an unresolved product, empty
      catalog result, and login-only cart/order reads for informational questions try the FAQ with the strict
      gate before the old reply. Narrow guard fix: "đặt hàng xong mà không thấy đơn" is a report, not a mutation.
- [x] P5 (scope gate is on by default; staging 22/25, see results below) Enable on staging (`AI_RETRIEVAL_GATE_ENABLED=true`), run `scripts/chat_benchmark.py` and the 16-question
      probe, record results here.

## Acceptance criteria

- Scope policy above holds end to end: on staging, every `out` question gets the refusal or no-information
  reply and none is answered from an unrelated FAQ or catalog item.
- Calibrate report: 0 `out` cases accepted, at least 95% of `in` cases accepted with an expected source at rank 1
  (or inside the evidence set given to the answer step), 0 `other` cases claimed.
- Backend suite stays green (826+ tests), Pint clean, freeze hash refreshed after every `app/` edit
  (run Pint first, then update `ChatPhase15CandidateFreezeTest`).
- Staging benchmark has no regression versus the 13/25 baseline recorded on 2026-12-06 (the remaining failures
  there were generated-vs-extract wording, plus two compound questions).

## How to resume

1. `cd ~/Developer/farta-market-be && git log --oneline -5` and check the checkboxes above.
2. Tests: `/opt/homebrew/opt/php@8.4/bin/php vendor/bin/pest`. Format: `vendor/bin/pint --dirty`.
3. Staging commands: `northflank exec service --projectId farta-staging --serviceId farta-api --cmd '...'`.
4. The user merges PRs themselves: `! gh pr merge N -R khanhlinhcode/BE_Farta-Market- --merge --delete-branch`.
5. Never invent shop policy numbers; the documents say "chưa công bố" until the owner confirms.

## Scope gate (2026-12-07)

Calibration on staging (dense top-1): `in` 0.846-0.930, `out`/offtopic 0.769-0.835, `out`/near_domain 0.834-0.858.
`ChatScopeGate::verdict()` (flag `AI_SCOPE_GATE_ENABLED`, thresholds `AI_SCOPE_DENSE_ACCEPT=0.865`,
`AI_SCOPE_DENSE_OUT=0.83`, `AI_SCOPE_DENSE_REJECT=0.846`): dense >= accept is IN; dense < out is OUT; in between,
shop vocabulary decides OUT / NEAR / IN. Offline on the dataset: 0 `out` accepted, 2 of 65 `in` refused
("Nhìn sao biết thịt đã bị ôi" is only reachable by dense; "Hạn sử dụng xem ở đâu" sits at 0.8459).
Without the vector index the gate fails open (old behaviour). Wired in `ChatController` at the knowledge route,
the clarification fallback, the empty catalog result and the empty retrieval path. Costs one extra Qdrant query on
those paths. Remaining: enable on staging after merge and run `scripts/chat_benchmark.py` plus the 16-question probe.

### Staging result (2026-12-07, after PR #21)

- Live on `farta-staging` (the only environment; Northflank builds `main`).
- Probe: "mưa", "bitcoin", "đội tuyển", "bánh mì tại nhà" get the out-of-scope reply; "giảm cân", "cài lại Windows"
  get the no-approved-information reply; password, return, shipping fee and meat storage questions still answered.
- `scripts/chat_benchmark.py`: 22/25 (baseline 13/25). Open failures: QR-expiry fact wording, and two compound
  questions (email verification + coupon, SePay + coupon).
- Phases: P3/P4 are superseded by the scope gate; a separate relevance gate for the FAQ path was not built.

Known issue, not caused by the gate: "Nhìn sao biết thịt đã bị ôi" is routed to the catalog and returns the guava
("ổi") because the router matches the word. Fix in the router, not the gate.

### Final staging result (2026-12-07, after PR #29)

- `scripts/chat_benchmark.py`: 25/25 (baseline 13/25). Generated wording is still informational: Groq returns 429
  `rate_limit_exceeded` (token quota), so answers degrade to the source text until the quota is raised.
- Fixes found while closing the benchmark: accented "ôi" no longer matches the product Ổi; the gate's vocabulary
  check only decides OUT below dense 0.846; near-scope questions try the FAQ before "no product"; account section
  gates cover "chưa nhận được email" and "chưa xác minh"; compound answers report `verified` when every part is;
  "đánh giá" and "giảm giá" are not price questions.
- The relevance-gate item "Known issue" above (ôi routing) is resolved.
