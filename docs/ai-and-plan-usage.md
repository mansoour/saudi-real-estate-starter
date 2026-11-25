# AI and plan usage

How the AI features and every metered feature work per plan: what counts, what is free, what is
sent to the AI, and where to change it.

> The numbers below are the starting values from `Database\Seeders\ProductionSeeder`. The live
> values are whatever is set in **Admin > Plans** (each plan's features and allowances).

## 1. Plans at a glance

| Feature (code) | What it is | Free | Pro | Team | Meter |
|---|---|---|---|---|---|
| `tasks` | Tasks a member keeps (the example feature) | 20 | 500 | Unlimited | `count`: what exists now |
| `extension` | The Chrome extension | yes | yes | yes | on/off |
| `ai_basic` | Assistant > Help (explain, translate) | 5 / month | 100 / month | 300 / month | `monthly` |
| `ai_writing` | Assistant > Writing | no | 30 / month | 100 / month | `monthly` |
| `ai_review` | Assistant > Review | no | 30 / month | 100 / month | `monthly` |
| `chat_assistant` | Personal answers in Ask, Telegram and WhatsApp | 3 / day | 30 / day | 100 / day | `daily` |
| `community_post`, `community_pictures`, `profile_comments` | Community | yes | yes | yes | on/off |
| `priority_support` | Contact messages answered first | no | no | yes | on/off |
| `languages`, `export` | Core: both languages, data download | yes | yes | yes | always on |

Monthly allowances reset each **plan month**, from the day the current plan started (or the account
was created on the free plan), so a yearly plan gets the allowance every month. The free plan's
allowances are a trial from sign-up, as long as set in Admin > Settings > Trials (0: no end); after it,
the free plan keeps only what has no allowance. A `count` allowance is a size, not a use: deleting a task makes room again.

Extra uses bought as packs (Admin > Billing > Extra uses) are spent after the monthly allowance and
last until the plan ends. A feature gets packs only when it has a price per extra use (seeded for
`ai_basic` and `chat_assistant`; set others in Admin > Billing > Extra uses).

## 2. Where it lives in the code

- `App\Billing\FeatureCatalog::FEATURES`: every feature code with its group, whether it is core,
  and its meter. `COUNTED` maps `count` features to their model.
- `App\Billing\Entitlements`: what a member's current plan includes.
- `App\Billing\FeatureUsage`: `used()`, `remaining()`, `canUse()`, `record()`, `limit()`,
  `summary()`; extra-use credits and the plan-month cycle.
- `App\Billing\UsageReport`: the rows on the usage page, the Chrome extension and the admin member
  page.
- Routes: the `feature:{code}` middleware refuses a switched-off feature with `feature_unavailable`.
- Failures: `ApiException('plan_limit_reached', 403, $usage->limitParams($user, $code))`, with the
  limit, when it resets and whether the trial ended; the app shows `errors.plan_limit_reached` with
  links to plans and extra uses.

## 3. The AI assistant

`App\Services\Ai\Assistant` builds the prompts; `MeteredAssistant` checks and records the allowance
only when an answer is given (a failed call costs nothing); `GeminiClient` calls Gemini with the
model set in Admin > Integrations and records each call's tokens and cost (Admin > Usage > AI costs).

| Endpoint | Feature | What is sent |
|---|---|---|
| `POST /api/v1/ai/help` (`explain`, `translate`) | `ai_basic` | the question and optional context, or the text and the target language |
| `POST /api/v1/ai/write` | `ai_writing` | the kind of text, the language, the member's facts and an optional draft |
| `POST /api/v1/ai/review` | `ai_review` | the kind of text and the text |
| `POST /api/v1/ai/ask` | `chat_assistant` for personal answers | the question; for personal answers the member's plan, onboarding goal and open tasks |

Nothing identifying (password, card, ID numbers) is ever sent; the assistant is told never to ask
for them. Answers are guidance: the app shows a disclaimer under them (Settings > General).

## 4. The knowledge base (Ask, Telegram, WhatsApp)

See ADR-016 in [decisions.md](decisions.md). General questions about the product are free for
everyone (with an hourly cap per person); personal ones use `chat_assistant`. Sources: FAQs, blog
posts, staff notes and verified answers, indexed with Gemini embeddings (`saas:knowledge-sync`
nightly). Staff review unanswered and poorly rated questions in Admin > Knowledge.

## 5. Staff AI tools

Blog article ideas and drafts (Admin > Blog > Article ideas), social posts (Admin > Studio) and
forum questions from Telegram use the same Gemini key. They are not counted against any member and
appear in AI costs under their own feature names.
