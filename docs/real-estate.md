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
| انضم مسوّقًا | Join as a marketer | Postponed | `/partners` stays the starter's partner program for now |
| بوابة المسوّق | Marketer portal | Postponed | `/partners/dashboard` stays as it is for now |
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
- **Marketers (postponed, 2026-12-21):** not built for now. The partner program stays as the
  starter has it and will be reworked later for marketers or something similar. The earlier
  idea, kept for then: marketers earn per closed deal, staff record the deal and the
  commission, and the marketer sees it in the portal.
- **Remove:** subscription plans (pricing, billing, usage limits), the community forum and
  the Chrome extension.
- **Keep:** the member app (`/app`): favourites, requests and payments. The shop was kept empty
  at first, then removed with its online payments on 2026-12-22 (ADR-020).

## Build plan

1. **Clean up (done 2026-12-21):** plans, community and extension removed; brand set to
   "Real Estate" / "عقارات" (placeholders, change in Admin > Branding); docs updated.
2. **Properties (done 2026-12-21):** property model (sale or rent, type, city and district,
   price, area, rooms, photos, location), admin screens to add and edit them, the list with
   filters and the map view, sale and rent pages, the property page.
3. **Requests (done 2026-12-21):** viewing and interest on the property page, request a
   property, list your property (with staff review into a listing), valuation request, all in
   one admin inbox with staff alerts.
4. **Marketers (postponed 2026-12-21):** dropped for now; the partner program will be
   reworked later.
5. **Pages (done 2026-12-21):** new home page, about, help, the policies and reviews with
   real estate content, in English and Arabic.

## How properties work (step 2)

- **Pages:** `/properties` (all), `/for-sale`, `/for-rent`, each as cards or `?view=map`, and
  `/properties/{address}` for one property. Admin → Properties adds and edits them.
- **Statuses:** Draft (staff only), Available and Reserved (listed), Sold and Rented (out of
  the lists, page kept with a badge), Archived (gone from the site).
- **Lists to choose from** (types, cities and districts, amenities, facings, furnishing, rent
  periods) are codes in `config/real_estate.php`; their names in English and Arabic are in
  `lang/*/properties.php`. To add a district, add its code under its city and a name in both
  files. The defaults cover 16 Saudi cities and their best-known districts.
- **Google Maps:** paste a browser key in Admin → Integrations → Maps to turn on the map view,
  the map on each property page and the pin picker in the admin form. Without a key, lists work
  and each property links to Google Maps from its coordinates.
- **Licence:** each property has a field for its REGA advertising licence number, shown on its
  page, as Saudi rules require.
- **Roles:** the "Property manager" role can manage properties and nothing else.
- **Demo data:** eight fictional properties in Riyadh and Jeddah (no photos), removed with
  `php artisan saas:remove-sample-data`.

## How requests work (step 3)

- **Forms:** the property page has "Book a viewing" (with a preferred day and time) and
  "Register interest". `/request-property`, `/list-your-property` (up to 10 pictures and an
  optional pin on the map) and `/valuation-request` have their own pages, linked in the footer
  and available for the menu. A mobile number is required (Saudi numbers are stored as
  `+9665…`); email is optional. Sold and rented properties take no requests and point to
  "Request a property" instead. Spam protection: a hidden field, reCAPTCHA when it is on
  (the contact form setting), and 10 requests an hour per address.
- **Admin → Requests:** every request by kind (viewing, interest, wanted, listing, valuation)
  and status (new, in progress, completed, cancelled), with a count of new ones in the menu.
  Each request has call, WhatsApp and email buttons, the details, the owner's pictures, an
  assignee and team notes. "Create the draft property" turns a property to list into a draft
  property with its details and pictures, for a property manager to complete and publish.
- **Alerts:** "Visitors' requests" in Admin → Staff alerts, on by default for the owner,
  property manager and support roles. Each staff member gets it on the channels they chose
  (the site, email, Telegram or WhatsApp). A visitor who gave an email gets a confirmation with
  the request number.
- **Roles:** the "Requests" permission goes to property managers and support. Turning a
  request into a property also needs "Properties".
- **Choices** (viewing times, valuation reasons, how many pictures) are in
  `config/real_estate.php`; names are in `lang/*/requests.php`.

## How the pages work (step 5)

- **Home page:** opens with a property search (sale or rent, city, type, words) that opens the
  property list, then featured properties (mark a property "featured" to put it first),
  services (request a property, list your property, valuation), properties by city, live counts,
  why us, how it works, reviews, questions and a closing call. Every section is switched on or
  off and reworded in Admin > Home page. The starter's animated hero is still there, off by
  default.
- **Payments:** request forms and owner listings can cost a deposit or a fee, paid by bank or
  e-wallet transfer with a receipt (Admin > Payments), or with Tabby or Tamara (ADR-021). There is no shop.
- **About, help, reviews, contact:** written for a real estate office. The help questions are
  seeded once (Admin > FAQs edits them).
- **Policies:** privacy, terms, cookies and refunds are written for a licensed real estate
  establishment in Saudi Arabia (PDPL, REGA licences, brokerage agreements, transfer payments
  and their refunds) and ship final (`LEGAL_DRAFT=false`). `LEGAL_DRAFT=true` brings the draft
  notice back while a text is under review.
- **Demo data:** fictional properties, two English articles and two reviews, removed
  with `php artisan saas:remove-sample-data --force`.

## Brand and design (2026-12-21)

- **Name and logo:** Teezaar / تيزار (`SAAS_NAME_EN`, `SAAS_NAME_AR`; Admin > Branding overrides
  it). The logo ships in `public/images/brand` (colour and reversed), the icon in
  `public/images/logo-mark.svg`, favicons and app icons in `public/` and `public/icons`, and the
  animated loader in `public/images/logo-loader.svg`. A logo uploaded in Admin > Branding
  replaces the shipped one. The full brand package (logo files, loaders, photos, social media
  designs) is in the local `visuals/` folder, which is not in the repository.
- **Theme:** the brand's colours: deep green `#063724` (shade 800 of the primary `#094F33`, used
  for buttons; the footer uses shade 900), gold `#CDAA71` and an ivory page `#FCF4E7` with white
  cards, Playfair Display for
  headings (shipped in `public/fonts`, OFL) and Inter for text. Admin > Branding > Styling can
  change colours and fonts; "Reset" returns to these.
- **Home page** follows the design reference: the opening (picture, headline, browse and tour
  buttons) with the search card (location, type, price range), About with three promises,
  featured properties in a scrolling row, and client reviews. The opening and About pictures
  and the tour video are set in Admin > Home page; until then the shipped photos
  (`public/images/home`) show, the opening flipped on English pages. The other sections (services, cities, counts, why us, how it works,
  questions, closing call) are off and can be switched on there.
- **Header:** the menu (Home, Properties, About, Reviews, Blog, Contact) and a "Browse
  properties" button; it is clear over the home page's opening until the page scrolls.
- **Footer:** dark green, with quick links, services, property types, the newsletter and the
  policies.

## Update round 2 (2026-12-22)

- **Types, cities, districts** are managed in Admin > Properties (Property types; Cities and
  districts) and read everywhere through `App\Support\RealEstateCatalog`. Something in use
  cannot be deleted, only switched off. Starting lists: `database/data/real_estate_places.php`.
- **Menu:** Home, About, Buy, Rent, Request a property, List a property, Valuation, Contact.
- **FAL licence:** Admin > Settings > Contact; shown in the footer, About, Contact and on every
  property (a property can carry another broker's licence).
- **Figures band** on the home page (years, deals, properties, cities), each counted from the
  site, set by staff, or counted plus a number (Admin > Home page > Statistics).
- **Property editor:** texts in one tab per language (one language is enough); connected
  services, use, condition, streets it faces, the advertising licence's end date. REGA offers no
  public service to read licences, so end dates are entered by hand; listings whose licence ends
  within 14 days are flagged and the "Advertising licences" staff alert goes out each morning.
- **Cities:** `/cities`, `/cities/{city}` and `/cities/{city}/{district}` with photos.
- **Home search:** Buy / Rent / All tabs and fields to type in or pick from (Arabic or English).
- **Member area (`/app`):** Favourites (the heart on properties) and My requests; request forms
  are filled in from the account. Tasks, the questionnaire and the app's AI page are gone.
- **Request forms** (Admin > Properties > Request forms): each form shown or not (hidden from
  every page when off), sign-in required or not, a payment (deposit or full price) and staff's
  own questions. Until a payment gateway is connected, the payment page shows the amount and
  staff mark requests paid by hand.

## Sign-in with a code (2026-12-22)

Ported from the sister project (alfakherah). "Log in" and "Sign up" open a window: a mobile
number (or an email) gets a 6-digit code; the code signs an existing account in (through
two-step sign-in when it is on) or, for someone new, asks their name and the other address.
Phone codes go by SMS through Tawked (key in Admin > Integrations > Tawked; Saudi, Kuwaiti,
Qatari and Omani mobiles) or a WhatsApp template (`LOGIN_CODES_PHONE_DRIVER=whatsapp`); with
no sender, only email is offered (phone codes go to the log on a development machine).
`users.phone` is a contact number; `users.login_phone` is only set from a phone proven by a code.
A first password, and changing the email or phone (Account > Email and phone), need a code.
The classic `/register` form now asks for the mobile with its country code.

After deploying: run the migration, paste the `tk_live_` key in Admin > Integrations > Tawked
(the card shows On and Live), and test on a real Saudi mobile: sign up by phone, sign out,
sign in again by phone, then by email. A `tk_test_` key only reaches the Tawked account
owner's own phone.

## Update round 3 (2026-12-22)

- **Requests to the end:** Admin > Requests shows each request's status with actions (start,
  complete, close, cancel, reopen), its payment (record it with the receipt reference, waive it,
  refund in full or in part), who follows it up, team notes and a history of every step. Each
  action can be emailed to the visitor. Filters: kind, status, payment, assigned to me. Any role
  can be given the work: Admin > Roles, permission "Requests".
- **Forms of staff's own:** Admin > Properties > Request forms > Add a form: a page at
  `/forms/{address}` with its introduction, questions, sign-in and payment settings, listed in the
  footer under Services while shown; its requests arrive under its name.
- **Header:** one "Sign in" (دخول) button opens the sign-in window; the figures band is slimmer.

## Projects (2026-12-22)

Land plans (مخطط أراضٍ) and developments, at /projects and /projects/{slug}, edited in Admin →
Projects (App\Models\Project, App\Models\ProjectPlot):

- **A project** has its type (land plan, residential or commercial project), name, about text and
  features (one a line) in each language, city and district, a map pin, a plan picture, a PDF
  brochure and up to 12 pictures. Draft until published; staff can preview a draft.
- **Plots** are added in bulk (from a number, how many, an area) and edited in one table: number,
  area, optional price, available / reserved / sold. The page counts them and shows the smallest
  available area.
- **The interactive plan:** with a plan picture, staff draw each plot on it (click its corners,
  finish); once every plot is drawn the page shows the picture with the plots coloured by status.
  Until then the page draws the plan from its **template**, in the style of Saudi plan drawings:
  a grid staff paint in Admin → Projects (resources/js/plan-editor.ts). Pick a tool (plot, a
  street of any listed width, a commercial road, an amenity: park, mosque, school, shops, parking,
  playground, clubhouse, pool, sports courts, health centre, gate, utilities, open space; or the
  eraser) and click or drag over the cells; insert, fill or delete whole rows and columns; undo;
  or start again from blocks. As many streets and amenities as needed, up to 40 by 40 cells. A
  row or column made only of streets is drawn as narrow as its street and labelled once; touching
  cells of one amenity become one labelled area; plots are numbered block by block (plots that
  touch), row by row (Project::planDrawing, used by the page and the PDF). Templates saved in the
  earlier blocks form are read as a grid. Tapping a plot shows its number, area, status and price (Western digits), with
  a WhatsApp link that names the plot.
- **The plan PDF (المخطط):** an uploaded PDF is offered when there is one; otherwise a designed PDF
  is made from the project in the site's colours and font (App\Services\Projects\ProjectBrochure,
  view projects/brochure-pdf): a cover, the about text and counts, the features and pictures, the
  plan as drawn from the template, the areas with prices from, every plot or unit with its price
  and status, and how to get in touch. It is cached per language until the project or its plots
  change.
- **Demo data:** "مخطط الأفق السكني" in Al Qirawan, 40 plots (21 available, 5 reserved, 14 sold),
  and the housing compound "مجمع واحة النرجس السكني" in Al Narjis, 24 villas of 300 and 360 m² from
  1,850,000 riyals (15 available, 4 reserved, 5 sold) around a clubhouse, a pool, a park, a
  playground, a mosque and parking.

The home search's price ranges are worked out from the listed properties for each tab (all, buy,
rent) at round numbers, with how many properties each holds (App\Support\PriceRanges); with fewer
than four listings the ranges in config/real_estate.php are used.
