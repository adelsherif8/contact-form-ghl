# Contact Form + GoHighLevel 2.6.57: form analytics and visit tracking

Branch `feature/analytics-tracking`, based on main 2.6.56. Nothing has been pushed or released.

## What I built

### A. Form analytics (Settings → Analytics)
- **The view is kept in the URL.** The existing presets and custom from/to range still work, and the range, form tab, compare change and window are now saved in the URL (`cfg_an_range`, `cfg_an_from`, `cfg_an_to`, `cfg_an_form`, `cfg_an_cmp`, `cfg_an_win`). A reload or a shared link opens the same view. Every chart and number follows the range.
- **Each form gets the full screen.** The All Forms / Implant Estimator / Aligner Quiz / Contact Form tabs are now links, and the server draws only the selected view. A form tab shows every chart the All Forms view shows, filtered to that form: Daily Submissions (with markers), Change History, Traffic Source, Form Leads & Conversions, GHL Send Rate, Quick Stats, the Conversion Rate table and the conversion line chart. Below those it shows that form's own cards: landing/direct funnels and drop-off points for the implant and aligner forms, and the Contact Form Conversion card.
- **Change history under Daily Submissions.** It reads from Claude Bridge (`cb_get_changes`). In a form tab it lists that form's changes plus the whole-site ones. Each row shows the date, title, form or page, a type badge (Form / Landing page / Website) and the 14-day impact badge. A row expands to show BEFORE / AFTER, details, pages and source. Admins can add, edit and delete entries (saved as source=manual); the bridge's duplicate rule produces a clear notice. Changes appear as markers on the daily chart, with their titles in the hover tooltip. Without the bridge, the section says "Change history needs Claude Bridge 1.12.5".
- **Settings saves log themselves.** Saving the plugin settings from its own settings screen logs each change (source=auto, title "Form settings: <field> changed", before/after = old/new value):
  - Each entry is linked to its form: `imp_*` → implant, `alg_*` → aligner, contact fields → contact.
  - Each changed aligner quiz step gets its own entry.
  - When more than 3 fields change in one save, they become a single entry.
  - Question JSON is turned into readable lines.
  - API keys and secrets are logged as "set (value not stored here)", never with their values.
  - Admin-only analytics labels and landing-page tracking lists are not logged.
  - Migrations and background updates do not log, because logging only happens when `option_page` is this plugin's settings form.
- **Compare mode.** Each change has a "Compare before / after" button:
  - **Windows:** 7 / 14 / 30 / 90 days, 14 by default. The change day is left out. When the change is recent, both windows shrink to match and the screen says "X days after so far".
  - **Headline:** a verdict, four headline stats and the step funnel, each before vs after with the change.
  - **Every chart switches to before vs after:**
    - the daily chart spans both windows, with the windows shaded and the change day marked;
    - traffic sources, form leads, GHL send rate and quick stats show before and after;
    - the conversion table shows Before / After / Change;
    - the line chart shades both windows;
    - the implant and aligner funnels and drop-off cards appear side by side.
  - **Verdict:** the maths and wording are copied from AutoShippers Forms 1.0.59: Improved / Declined / No clear change (±10% relative) / Not enough data (<30 visits or <5 submissions) / Too early (<3 days) / Traffic changed / Cannot compare. Tracker-outage days are left out.
  - **Warnings:** the panel warns "Another change happened in this window: …" and shows the caveat note.
  - Exit compare returns to the normal range.
- **Safety.** Every section renders inside its own try/catch, with output buffered so a half-drawn section is dropped and replaced by "This section could not load (…)". The whole body is also wrapped in `cfg_render_analytics_inner()`.

### B. Visit-level tracking (all three dental forms)
- **Browser events.** Each call goes through `cfgCbTrack()`, which only calls `window.cbTrack` if it exists, never throws, and queues events briefly if the bridge script loads late.
  - `form_view` on every page load (no once-per-visit limit), followed by the first `step`.
  - `form_start` on first interaction.
  - `step` {step, step_n} every time a step is reached, including Back.
  - `answer` on choice steps only:
    - aligner: Yes/No and image cards;
    - implant: option buttons and the offer choice;
    - contact: patient type and treatment dropdown only.
  - `error` covers:
    - validation failures (field names only);
    - the browser's own required-field block on the implant lead form;
    - Next pressed with no choice on the aligner;
    - failed submits (`submit_failed: …`);
    - `network_error`.
  - The aligner v2 preview records nothing, as before.
- **Visit id.** `cb_sid` is sent with each submission (`cfgCbSid()`; empty without the bridge).
- **Server events.**
  - `cb_track_event(submit)` runs after the GHL call, with entry_id (`cfg_log_entry()` now returns the insert id), the GHL contact id, or the GHL error text. It also runs when GHL can't be reached.
  - `spam` is sent for the honeypot on all three forms, and for reCAPTCHA missing or low score on the contact form.
  - Every call is guarded with `function_exists()` and try/catch.
- **`ver`** = `2.6.57/<md5[0..6]>` of that form's settings: `imp_*` for implant; `alg_*` plus the quiz steps for aligner; the remaining contact and styling fields for contact. Credentials and admin labels are left out.
- **No personal data.** Events never include names, emails, phones or anything typed. The tests check for this.
- **What did not change:** the GHL payload, field mapping, tags, form design, questions and validation. The existing `cfg_track` events still fire.

## Files changed
- `contact-form-ghl.php`:
  - version 2.6.57 in the header and a new `CFG_VERSION` constant;
  - the old 860-line analytics renderer replaced by a guarded wrapper;
  - the AJAX refresh now takes form/cmp/win;
  - the range bar is restored from the URL, with URL-state JS for tabs, compare links and the add/edit toggles;
  - visit-tracking helpers (`cfg_vt_*`) plus the client and server calls in the three forms;
  - `cfg_log_entry()` returns the entry id;
  - admin includes are loaded last, only in wp-admin, and only if the files exist.
- `includes/analytics-data.php` (new): data queries, before/after metrics and tracker-gap detection.
- `includes/analytics-history.php` (new): change history, verdict, compare, add/edit/delete handlers and auto-logging.
- `includes/analytics-page.php` (new): the screen and its styles.
- `.github/workflows/release.yml`: **adds `includes/` to the release ZIP** (without this the new files would not ship. The plugin would still work, but the analytics would show a "files are missing" notice).
- `release.js`: also bumps `CFG_VERSION` and `git add`s `includes/`.
- `package.json`: 2.6.57.
- The front-end forms never load anything from `includes/`.

## Tests
- `php -l` passes on all four PHP files. `node --check` passes on every inline form script, taken from the rendered forms.
- **Front-end walk-throughs.** The three shortcodes were rendered through a WordPress stub harness and walked end to end in Chrome with Playwright, in four modes:
  - bridge present;
  - bridge loaded late;
  - no bridge;
  - `cbTrack`/`cbSid` that throw.

  In every mode each form sent exactly 1 submission, there were 0 page errors, and the legacy `cfg_track complete` still fired. `cb_sid` was sent with the bridge and empty without it. No personal data appeared in any event.
- **Server.** All three submit handlers were run against a private throwaway MySQL. The GHL payload and the response were byte-identical to 2.6.56 for contact, aligner, implant, all three honeypots and a GHL 422. The handlers also work with no bridge functions present.
- **Admin.** All views were rendered against 70 days of seeded data, including a tracker outage: all forms; each form; custom range; compare all / aligner 14d / aligner 30d / implant 7d / contact "too early"; today.
  - 0 failed sections, 24–52 queries and under 80 ms per view.
  - Auto-log, add / duplicate / edit / delete, the AJAX refresh, "no bridge" and "includes missing" all behaved as expected.
  - Chrome UI test (16/16 pass): the view opens from the URL, tab and range clicks update the URL, compare and window survive a reload, Exit returns to the custom range, Add/Cancel work, and there are no JS errors.

### Recorded cbTrack events, one full walk-through per form (bridge mode)
```
=== contact · mode=bridge ===
  form_view  {"form":"contact","ver":"2.6.57/df3930"}
  step       {"form":"contact","ver":"2.6.57/df3930","step":"details","step_n":1}
  form_start {"form":"contact","ver":"2.6.57/df3930","step":"details","step_n":1}
  error      {"form":"contact","ver":"2.6.57/df3930","step":"details","step_n":1,"error":"invalid: firstName,lastName,email,phone,treatment,patient_type,terms"}
  answer     {"form":"contact","ver":"2.6.57/df3930","step":"details","step_n":1,"answer":"patient_type=New patient"}
  answer     {"form":"contact","ver":"2.6.57/df3930","step":"details","step_n":1,"answer":"patient_type=New patient; treatment=General Dentistry"}
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0

=== aligner · mode=bridge ===
  form_view  {"form":"aligner","ver":"2.6.57/ba632a"}
  step       {"form":"aligner","ver":"2.6.57/ba632a","step":"intro_0","step_n":1}
  form_start {"form":"aligner","ver":"2.6.57/ba632a","step":"intro_0","step_n":1}
  step       {"form":"aligner","ver":"2.6.57/ba632a","step":"prev_orthodontic","step_n":2}
  error      {"form":"aligner","ver":"2.6.57/ba632a","step":"prev_orthodontic","error":"no_choice"}
  answer     {"form":"aligner","ver":"2.6.57/ba632a","step":"prev_orthodontic","step_n":2,"answer":"Yes"}
  step       {"form":"aligner","ver":"2.6.57/ba632a","step":"dental_work","step_n":3}
  answer     {"form":"aligner","ver":"2.6.57/ba632a","step":"dental_work","step_n":3,"answer":"Yes"}
  step       {"form":"aligner","ver":"2.6.57/ba632a","step":"teeth_alignment","step_n":4}
  answer     {"form":"aligner","ver":"2.6.57/ba632a","step":"teeth_alignment","step_n":4,"answer":"Very crowded"}
  step       {"form":"aligner","ver":"2.6.57/ba632a","step":"bite_issues","step_n":5}
  answer     {"form":"aligner","ver":"2.6.57/ba632a","step":"bite_issues","step_n":5,"answer":"Overbite"}
  step       {"form":"aligner","ver":"2.6.57/ba632a","step":"has_insurance","step_n":6}
  answer     {"form":"aligner","ver":"2.6.57/ba632a","step":"has_insurance","step_n":6,"answer":"Yes"}
  step       {"form":"aligner","ver":"2.6.57/ba632a","step":"content_6","step_n":7}
  step       {"form":"aligner","ver":"2.6.57/ba632a","step":"contact_7","step_n":8}
  error      {"form":"aligner","ver":"2.6.57/ba632a","step":"contact_7","error":"invalid: firstName,lastName,phone,email"}
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0

=== implant · mode=bridge ===
  form_view  {"form":"implant","ver":"2.6.57/d9515f"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"intro","step_n":1}
  form_start {"form":"implant","ver":"2.6.57/d9515f","step":"intro","step_n":1}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"router","step_n":2}
  answer     {"form":"implant","ver":"2.6.57/d9515f","step":"router","step_n":2,"answer":"One missing tooth"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"a1","step_n":3}
  answer     {"form":"implant","ver":"2.6.57/d9515f","step":"a1","step_n":3,"answer":"Front"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"a2","step_n":4}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"a1","step_n":3}
  answer     {"form":"implant","ver":"2.6.57/d9515f","step":"a1","step_n":3,"answer":"Front"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"a2","step_n":4}
  answer     {"form":"implant","ver":"2.6.57/d9515f","step":"a2","step_n":4,"answer":"Tooth hasn't been removed yet"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"a3","step_n":5}
  answer     {"form":"implant","ver":"2.6.57/d9515f","step":"a3","step_n":5,"answer":"Yes"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"a4","step_n":6}
  answer     {"form":"implant","ver":"2.6.57/d9515f","step":"a4","step_n":6,"answer":"Tooth already missing"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"ins","step_n":7}
  answer     {"form":"implant","ver":"2.6.57/d9515f","step":"ins","step_n":7,"answer":"Yes (I have coverage)"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"summary","step_n":8}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"lead","step_n":9}
  error      {"form":"implant","ver":"2.6.57/d9515f","step":"lead","error":"invalid: firstName,lastName,email,phone"}
  step       {"form":"implant","ver":"2.6.57/d9515f","step":"result-single","step_n":10}
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0
```
Server events in the same tests: `submit {form, ver, entry_id, ghl_id:"ghlContact123", error:""}` for each form; `submit {…, ghl_id:"", error:"locationId is invalid"}` on a GHL 422; `spam {spam:"honeypot"}` for each form.

### Walk-through summary (all modes)
```
=== contact · mode=bridge ===
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0
=== aligner · mode=bridge ===
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0
=== implant · mode=bridge ===
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0
=== contact · mode=late ===
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0
=== aligner · mode=late ===
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0
=== implant · mode=late ===
  submissions sent: 1; cb_sid sent: "testsid12345abc"; page errors: 0
=== contact · mode=none ===
  submissions sent: 1; cb_sid sent: ""; page errors: 0
=== aligner · mode=none ===
  submissions sent: 1; cb_sid sent: ""; page errors: 0
=== implant · mode=none ===
  submissions sent: 1; cb_sid sent: ""; page errors: 0
=== contact · mode=throw ===
  submissions sent: 1; cb_sid sent: ""; page errors: 0
=== aligner · mode=throw ===
  submissions sent: 1; cb_sid sent: ""; page errors: 0
=== implant · mode=throw ===
  submissions sent: 1; cb_sid sent: ""; page errors: 0
ALL CHECKS PASSED
```

## What I could not do
- I could not test on a real WordPress install: downloading WordPress was blocked in this environment. I used a stub harness with real MySQL and Chrome instead. Please click through Settings → Analytics on a staging clinic once before rolling out.
- The aligner's `step` keys for steps without a field key are type + position (`intro_0`, `content_6`, `contact_7`). They are stable unless the steps are reordered.
- The before/after funnel uses the existing session-based events, so its numbers stay comparable with the old charts.

## Release (after review)
Merge `feature/analytics-tracking` into `main`, then:
```
git checkout main && git merge --no-ff feature/analytics-tracking && git tag v2.6.57 && git push origin main && git push origin v2.6.57
```
(The version is already 2.6.57 on the branch, so `npm run release 2.6.57` would stop at "nothing to commit". Plain `npm run release` would ship it as 2.6.58 instead, which also works.)
