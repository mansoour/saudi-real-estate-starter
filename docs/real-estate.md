# Real estate website: product brief

The single source of truth for what the site does. Update it whenever a decision is made.

## Starting point

The project starts from the Store Laravel Starter (Laravel 13, Vue 3, Tailwind, English and
Arabic). It brings accounts, roles, a full administration with an audit log, right to left
Arabic, Arabic-aware search, WhatsApp and Telegram bots, email, notifications, payments,
file storage, SEO tags and sitemaps.

## Pages (owner's list, 2026-12-21)

"Exists" means the starter already has the page and it needs real estate content and
styling. "New" means it has to be built.

| Page (Arabic) | English | Status | Starter route / notes |
|---|---|---|---|
| الصفحة الرئيسية | Home | Exists, rebuild | `/`: rebuild around property search and featured listings |
| من نحن | About us | Exists | `/about` |
| بيع | For sale | New | Property list filtered to sale |
| إيجار | For rent | New | Property list filtered to rent |
| قائمة العقارات (قائمة أو خريطة) | Property list (list or map view) | New | Filters, sorting, list and map views |
| صفحة العقار | Property page | New | Photos, details, location map, similar properties |
| اطلب معاينة أو سجّل اهتمامك | Request a viewing / register interest | New | Form on the property page |
| اطلب عقار | Request a property | New | Visitor describes what they want; staff follow up |
| اعرض عقارك | List your property | New | Owner submits a property; staff review it |
| طلب تقييم عقار | Property valuation request | New | Form; staff follow up |
| المدونة | Blog | Exists | `/blog` |
| التقييمات | Reviews | Exists | `/reviews` (testimonials) |
| تواصل معنا | Contact us | Exists | `/contact` |
| انضم مسوّقًا | Join as a marketer | Exists, reshape | `/partners` (partner program) |
| بوابة المسوّق | Marketer portal | Exists, reshape | `/partners/dashboard` |
| المساعدة | Help | Exists | `/help` (FAQs) |
| سياسة الخصوصية | Privacy policy | Exists | `/privacy` |
| شروط الاستخدام | Terms of use | Exists | `/terms` |
| سياسة الاسترداد والاسترجاع | Refund and return policy | Exists | `/refunds` |
| سياسة ملفات تعريف الارتباط | Cookie policy | Exists | `/cookies` |

Every new request form (viewing, interest, request a property, list your property, valuation)
lands in the administration as a request that staff can assign, follow up and close, and
notifies staff by email and WhatsApp.

## Decisions (2026-12-21)

- **Listings:** only staff publish. Owners send a property through "List your property";
  staff review it, then publish it as a listing (or reject it).
- **Map:** Google Maps, for the list's map view and the property page. The API key is
  entered in admin → Integrations (encrypted, like the other keys).
- **Marketers:** earn per closed deal. A marketer shares their link or brings a client; when
  a sale or rental closes, staff record the deal and the commission in the administration,
  and the marketer sees it in the portal. Builds on the starter's partner program.
- **Remove:** subscription plans (pricing, billing, usage limits), the community forum and
  the Chrome extension.
- **Keep:** the shop, cart and checkout stay for now.

## Build plan

1. **Clean up (done 2026-12-21):** plans, community and extension removed; brand set to
   "Real Estate" / "عقارات" (placeholders, change in Admin > Branding); docs updated.
2. **Properties:** property model (sale or rent, type, city and district, price, area,
   rooms, photos, location), admin screens to add and edit them, the list with filters
   and the map view, sale and rent pages, the property page.
3. **Requests:** viewing and interest on the property page, request a property, list your
   property (with staff review into a listing), valuation request, all in one admin inbox
   with email and WhatsApp alerts.
4. **Marketers:** reshape the partner program into the marketer program, deals and
   commissions, and the marketer portal.
5. **Pages:** new home page, about, help, the policies and reviews with real estate
   content, in English and Arabic.
