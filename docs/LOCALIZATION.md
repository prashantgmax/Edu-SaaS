# Localization (Hindi & English)

SRS §19 requires Hindi and English. Created in Phase 1 (2026-11-29).

## 1. Rules

1. **No hardcoded UI text.** Every string shown to a user (Blade, validation, API messages, enums, notifications, PDFs) comes from a translation key.
2. **Both languages, always.** A key added to `lang/en/<file>.php` is added to `lang/hi/<file>.php` in the same change. `tests/Unit/Localization/TranslationKeysTest` fails when:
   - a file exists in one language only,
   - a key is missing in either language,
   - a value is empty,
   - `:placeholders` differ between the two languages.
3. **PHP array files, not JSON**, grouped by module (`common`, `errors`, `api`, `enums`, `public`, later `registration`, `nomination`, …).
4. **Stored bilingual data** (masters, plans, positions, CMS pages) uses `*_en` / `*_hi` columns (T-02), never a translation file.
5. Hindi text is stored as UTF-8 in `utf8mb4` columns; `DatabaseTest` round-trips a Hindi name with conjuncts.

## 2. Files (Phase 1)

| File | Content |
|---|---|
| `common.php` | Navigation, buttons, language switcher, layout labels |
| `errors.php` | Error pages `http_401` … `http_503` (title + message) |
| `api.php` | API envelope messages |
| `enums.php` | Status labels: membership (7), nomination (6), election lifecycle, payment, ticket, notification channel |
| `public.php` | Public home page |
| `validation.php` | All Laravel validation messages (Hindi translated in full) + `attributes` |
| `auth.php`, `passwords.php`, `pagination.php` | Laravel defaults, Hindi translated |

## 3. Choosing the language (`App\Http\Middleware\SetLocale`)

| Context | Order of precedence |
|---|---|
| Web | 1. signed-in user's `users.locale` → 2. session `locale` → 3. `APP_LOCALE` (en) |
| API `/api/*` | 1. `Accept-Language` header (en / hi) → 2. token user's `users.locale` → 3. `APP_LOCALE` |

- The switcher is a plain POST form (`POST /locale`, route `locale.switch`, CSRF-protected, throttled 30/min) that works without JavaScript. For a signed-in user it also saves the preference.
- Responses carry `Content-Language`.
- `User` implements `HasLocalePreference`, so queued notifications use the member's language.
- API error responses for unmatched routes apply `Accept-Language` in `ApiExceptionRenderer` (the `api` middleware group does not run for unmatched routes).

## 4. Fonts

- Web: self-hosted **Noto Sans** (Latin) and **Noto Sans Devanagari** (weights 400/500/700) via `@fontsource`, bundled by Vite. On `:lang(hi)` the Devanagari face comes first and line height is 1.7 so matras are not clipped.
- Fallbacks: Nirmala UI / Mangal (Windows), system sans-serif.
- Error pages use the same font stack without Vite.

## 5. PDF — Hindi rendering spike (C-08)

**Result (2026-11-29): DomPDF FAILS for Hindi. Decision required.**

Method: `php artisan eams:pdf-sample` renders `App\Support\Pdf\HindiPdfSample` (pre-base matra ि, conjuncts क्ष / त्र / ज्ञ / श्र / द्व, reph र्, nukta, anusvara, chandrabindu, ₹, membership and election terms). Because no PDF rasterizer is available on the dev machine, the output was checked by decoding the glyph stream inside the PDF.

| Check | DomPDF 3.1.6 | mPDF 8.3.1 (scratch test only, not installed in the project) |
|---|---|---|
| Loads WOFF fonts (what `@fontsource` ships) | **No** — php-font-lib fails to decompress; a bad path silently falls back to DejaVu/Helvetica, which have no Devanagari glyphs | n/a (TTF used) |
| Embeds a Devanagari TTF | Yes (tested with a system TTF) | Yes (bundled GNU FreeSerif) |
| `किताब` (pre-base ि) | Written in logical order `0915 093F 0924 093E 092C` — ि stays after क → **drawn wrong** | Shaped |
| `क्षेत्र` (7 code points) | 7 nominal glyphs `क ् ष े त ् र` → **halant visible, no conjuncts** | **3 glyphs** (क्ष + े + त्र ligatures) |
| `श्रीमती` (7 code points) | 7 nominal glyphs | 5 glyphs (श्र ligature) |
| `कार्य` (reph) | 5 nominal glyphs, no reph | 4 glyphs (reph applied) |

Why DomPDF cannot be fixed by configuration: its CPDF backend writes text with CID = Unicode code point and maps each CID to the font's nominal glyph. It has no OpenType GSUB/GPOS shaping, so it can neither substitute conjunct glyphs nor reorder vowel signs.

**Options for the Project Owner (C-08 / T-07):**

1. **mPDF for PDFs that contain Hindi** (ID card, receipts, result PDFs, reports in Hindi), DomPDF kept for English-only PDFs — smallest change to the SRS stack. *(Recommended in Phase 1 without noting that mPDF is GPL-2.0-only; check that against how the software is delivered before choosing it.)*
2. mPDF for all PDFs — one engine, simpler maintenance.
3. Headless Chromium (e.g. Browsershot) — best fidelity, but adds Node/Chromium to the production server.
4. Keep DomPDF only — PDFs must then be **English-only**.

Until decided: the PDF layout (`components/layouts/pdf.blade.php`) uses DejaVu Sans and **no Hindi text may be put into PDFs**. Every PDF goes through `App\Support\Pdf\PdfRenderer`, so the engine can be swapped in one binding (`AppServiceProvider`). A redistributable Devanagari **TTF** (Noto Sans Devanagari, OFL) is needed for options 1–3; `@fontsource` ships only WOFF/WOFF2.

## 6. Adding a new string — checklist

1. Add the key to `lang/en/<file>.php` **and** `lang/hi/<file>.php`.
2. Use `__('file.key')` in Blade / PHP; pass dynamic values as `:placeholders`.
3. For validation attributes, add `attributes.<field>` in both `validation.php` files.
4. Run `php artisan test --filter=TranslationKeysTest`.
