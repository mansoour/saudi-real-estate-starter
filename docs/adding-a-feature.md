# Adding a feature

The starter's **Tasks** feature is the worked example: a member-owned record, an API, a Vue page,
a plan limit, translations, a Telegram section and tests. Copy its shape for your own feature.

| Part | Tasks example |
|---|---|
| Migration | `database/migrations/2026_01_01_000800_create_tasks_table.php` |
| Model and factory | `app/Models/Task.php`, `database/factories/TaskFactory.php` |
| Policy | `app/Policies/TaskPolicy.php` (another member's task answers 404) |
| Form Request | `app/Http/Requests/Api/TaskRequest.php` |
| Controller | `app/Http/Controllers/Api/V1/TaskController.php` |
| API Resource | `app/Http/Resources/TaskResource.php` |
| Route | `routes/api.php`, under `verified.api` and `feature:tasks` |
| Plan limit | `app/Billing/FeatureCatalog.php` (`FEATURES`, `COUNTED`) and the seeded allowances |
| Vue page | `resources/app/src/api/tasks.ts`, `resources/app/src/pages/TasksPage.vue`, the router and the app menu (`App.vue`) |
| Translations | `lang/en/app.php` and `lang/ar/app.php` under `app.tasks.*` |
| Telegram | `app/Services/Telegram/App/Sections/TasksSection.php` |
| Tests | `tests/Feature/Api/TaskApiTest.php`, `tests/Feature/FeatureUsageTest.php` |

## Steps

1. **Model.** `php artisan make:model Project -mf --no-interaction`. Give the table a `user_id`
   foreign key with `cascadeOnDelete()` so account deletion removes it, and add the model to the
   data export (`App\Services\Account\DataExportService`).

2. **Access.** `php artisan make:policy ProjectPolicy --model=Project`. Return
   `Response::denyAsNotFound()` for anything that is not the member's own.

3. **API.** A Form Request with the rules, a thin controller under `Api\V1`, an API Resource that
   lists its fields explicitly, and routes in `routes/api.php` inside the `verified.api` group.
   Expected failures throw `App\Exceptions\ApiException` with a stable code; add the code's text to
   `lang/*/errors.php`.

4. **Plan limit (optional).** Add the code to `FeatureCatalog::FEATURES` with its group and meter:
   `count` (what exists now; add the model to `COUNTED`), `monthly`, `daily`, or `null` for on/off.
   Add `->middleware('feature:projects')` to the routes, check `FeatureUsage::canUse()` before
   creating, and `record()` after a metered use. Seed the feature and its allowances in
   `ProductionSeeder::features()` and `plans()`, or set them in Admin > Plans. Add its name under
   `app.features.*` in both languages.

5. **Screens.** For the member app: an API module in `resources/app/src/api/`, a page in
   `resources/app/src/pages/`, a route in `resources/app/src/router/`, and a menu entry in
   `App.vue`. Use translation keys only (`t('app.projects.title')`) and logical Tailwind utilities.
   For a public or admin page: a Blade view and a controller, and a sidebar entry in
   `App\Support\AdminSections`.

6. **Translations.** Add every key to `lang/en/*.php` and `lang/ar/*.php`, then:

   ```bash
   php artisan translations:check
   php artisan catalog:export
   ```

7. **Notifications (optional).** Add a type to `App\Notifications\NotificationCatalog::TYPES` and
   its texts under `notifications.types.*` and `notifications.preferences.types.*`; send it with
   `$user->notify(new MemberNotification('type', $params, $url))`.

8. **Tests.** A feature test for the API (happy path, validation codes, another member's record,
   the plan limit) and a Vitest spec for the page when it has logic. Run Pint and the test suites
   before committing ([development.md](development.md)).
