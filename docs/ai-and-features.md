# AI and features

How the AI features and every metered feature work: what counts, what is free, what is sent to
the AI, and where to change it.

> The numbers below are the starting values from `Database\Seeders\ProductionSeeder`. The live
> values are whatever is set in **Admin > Features**.

## 1. Features at a glance

| Feature (code) | What it is | Allowance per member | Meter |
|---|---|---|---|
| `tasks` | Tasks a member keeps (the example feature) | Unlimited | `count`: what exists now |
| `ai_basic` | Assistant > Help (explain, translate) | 30 / month | `monthly` |
| `ai_writing` | Assistant > Writing | 10 / month | `monthly` |
| `ai_review` | Assistant > Review | 10 / month | `monthly` |
| `chat_assistant` | Personal answers in Ask, Telegram and WhatsApp | 10 / day | `daily` |
| `languages`, `export` | Core: both languages, data download | always on | none |

Monthly allowances start again on the 1st of each month and daily ones at midnight, in the
business time zone (`SAAS_BUSINESS_TIMEZONE`). Staff switch any feature but the core ones off for
everyone, or change its allowance (empty: unlimited), in Admin > Features.

## 2. Where it lives in the code

- `App\Billing\FeatureCatalog::FEATURES`: every feature code with its group, whether it is core,
  and its meter. `COUNTED` maps `count` features to their model.
- `App\Billing\Entitlements`: whether a feature is on, and its allowance.
- `App\Billing\FeatureUsage`: `used()`, `remaining()`, `canUse()`, `record()`, `limit()`,
  `summary()` and the month and day windows.
- Routes: the `feature:{code}` middleware refuses a switched-off feature with `feature_unavailable`.
- Failures: `ApiException('limit_reached', 403, $usage->limitParams($user, $code))`, with the
  limit and when it resets; the app shows `errors.limit_reached`.

## 3. The AI assistant

`App\Services\Ai\Assistant` builds the prompts; `MeteredAssistant` checks and records the allowance
only when an answer is given (a failed call costs nothing); `GeminiClient` calls Gemini with the
model set in Admin > Integrations and records each call's tokens and cost (Admin > Usage > AI costs).

| Endpoint | Feature | What is sent |
|---|---|---|
| `POST /api/v1/ai/help` (`explain`, `translate`) | `ai_basic` | the question and optional context, or the text and the target language |
| `POST /api/v1/ai/write` | `ai_writing` | the kind of text, the language, the member's facts and an optional draft |
| `POST /api/v1/ai/review` | `ai_review` | the kind of text and the text |
| `POST /api/v1/ai/ask` | `chat_assistant` for personal answers | the question; for personal answers the member's onboarding goal and open tasks |

Nothing identifying (password, card, ID numbers) is ever sent; the assistant is told never to ask
for them. Answers are guidance: the app shows a disclaimer under them (Settings > General).

## 4. The knowledge base (Ask, Telegram, WhatsApp)

See ADR-016 in [decisions.md](decisions.md). General questions about the product are free for
everyone (with an hourly cap per person); personal ones use `chat_assistant`. Sources: FAQs, blog
posts, staff notes and verified answers, indexed with Gemini embeddings (`saas:knowledge-sync`
nightly). Staff review unanswered and poorly rated questions in Admin > Knowledge.

## 5. Staff AI tools

Blog article ideas and drafts (Admin > Blog > Article ideas) and social posts (Admin > Studio) use
the same Gemini key. They are not counted against any member and
appear in AI costs under their own feature names.
