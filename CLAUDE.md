# TaraBasa AI: project context for Claude Code

Read automatically at the start of every session. It is the SHORT, CURRENT version (rewritten 2026-11-18).
The long log of every decision, test and bug from August to November 2026 is `docs/HISTORY.md` (the old
CLAUDE.md, word for word). If this file and the history disagree, this file and the code win.

Other pages that are kept current:
- `docs/FINISH-CHECKLIST.md`: what only a person can still do (tests with real children, settings, manuscript).
- `docs/KEEP-IT-ALIVE.md`: what runs where, who owns each account, what can break it, a monthly routine.
- `mobile/HANDOVER.md`: how to build the phone app and what each version contains.
- `docs/legal/LEGAL-RISK-REGISTER.md` and `docs/legal/DATA-INVENTORY.md`: the legal list and the facts behind it.
- `docs/README.md`: which reference folder is current and which is stale. Read it before using anything in `/docs`.
- `/how-it-works` (public page, `HowItWorksController`): every rule the app uses, with the numbers read from the config.

## What this project is

TaraBasa AI is an adaptive reading intervention platform for Grade 1 to 3 Filipino learners. It is a capstone/thesis
project by a 4 person team (BS Information Technology, University of Cebu Banilad). Four actors: Learner, Teacher,
Parent, Admin. Website for all four; the phone app (Android) covers Learner, Teacher and Parent. Admin is website only.

"AI" in this project means: a speech recognition service (Vosk, run by a teammate), an activity writing service
(Google Gemini, run by a teammate), a formula based recommender (run by a teammate), plus WRITTEN RULES in this
repository (mistake patterns, alerts, progression, "can this child read it", generation basis). **Nothing was
trained and there is no dataset of children's recordings.** Say this plainly whenever AI comes up. The numbers in
the rules are the team's own choices; they are in `config/*.php` so a teacher or the adviser can change them.

## How to work with the owner (these override convenience)

- The owner is a beginner with git and code. Explain in plain language. Walk through GUI steps. Short, honest status.
- **Never commit or push without the owner's explicit word.** Never merge into the live branch without it.
  Before any merge: tests pass on the merged code. After the deploy: check the live pages from outside.
- Work step by step in the order agreed. Do not start a new task while agreed steps are open.
- Never say "ready" while gaps remain. End an audit with three lists: fixed / still open / only a real test shows.
  The app has only ever been tested with computer voices: no real child, microphone or class has used it.
- Show an approval preview (a published Artifact mock) BEFORE a redesign. Adult roles get a calmer look than the Learner.
- **Every change to the website or the phone app, even a small one, gets a REAL preview** before it is committed, pushed or
  merged (owner's rule, 2026-11-25): real screenshots of the changed screens from the running app (computer and phone size,
  demo accounts only, never a real child), and a hosted preview link when the owner wants to click around. A hand-drawn mock does
  not count. If a change has no visible screen (a server rule), say so and show the proof instead (the behaviour on the running app
  and the tests). Say plainly what changed and what did not.
- A new phone build (APK): say what it contains first. Do not send or install anything for the owner.
- Do not create accounts on the LIVE site. Do not read `.env` values (the tool blocks it and it is never needed).
  Never put a real password in a file or a chat. Never commit `client_secret*.json`, key files or `.env*`.
- Every feature needs a basis the adviser can accept (MATATAG curriculum, DepEd Phil-IRI, a real study). Write to the
  adviser respectfully, never as a command. Do not invent citations; mark what was only found by search.
- Copy rules for anything a user reads: no emoji, no dashes used as punctuation. (Avatars the child picks are data, not decoration.)
- The tech stack below is confirmed. Do not change it without asking.

## Tech stack (confirmed)

- **Backend:** Laravel 13 on PHP 8.4 (production image `php:8.4-cli`; local Windows PHP is 8.5 at `F:\php`). Blade pages with plain CSS in `public/css` (no Tailwind or Vite in the pages).
- **Database:** TiDB Cloud Starter (MySQL compatible, Singapore, free) in production; SQLite (`database/database.sqlite`) locally; tests use SQLite in memory. Never point `RefreshDatabase` at a real database (it drops every table). Sessions are in the database.
- **Hosting:** Render free web service `tarabasa-ai`, Docker, region Singapore, https://tarabasa-ai.onrender.com. It sleeps after about 15 quiet minutes (about a minute to wake) and has 512 MB and no persistent disk. Railway was used before (trial ended 2026-10-05); `render.yaml` is the blueprint. Health check path is intentionally EMPTY in the Render dashboard.
- **Auth:** Teacher, Parent, Admin use session login on the website and Sanctum bearer tokens on the phone (`/api/auth/*`). A Learner has its own `learner` guard (code + 4 digit PIN, no email). `EnsureTokenActor` (`token.actor:learner|teacher|parent`) fences which token may reach which API group.
- **Email:** Gmail API over HTTPS (`MAIL_MAILER=gmail-api`, sender `tarabasaai.noreply@gmail.com`, token in `GMAIL_SEND_REFRESH_TOKEN`). NOT SMTP (Render free blocks the ports), NOT Brevo, NOT Resend. If the token expires: Admin, System health, Reconnect Gmail.
- **Teammate services (owner BldZeuz, free Render services, they sleep too):** Reading-api (Vosk, has NO password), the activity generator `gemini_activity_gen` (`X-App-Key`), `Adaptive_Recommendator` (deployed as v1.0.0; the app speaks v1 and v2, picked from the service's `/health`). Never rebuild their logic in PHP: call them over HTTP through `ReadingAiClient`, `ActivityAiClient`, `AdaptiveRecommendatorClient`.
- **Phone app:** `mobile/`, Expo SDK 57, React Native 0.86, TypeScript. Plain navigation in `App.tsx`/`Main.tsx`/`AccountApp.tsx` (NOT Expo Router, although the template's `mobile/AGENTS.md` says so). Learner, Teacher and Parent screens. The manuscript still says Kotlin: a document edit for the team.
- **No third parties:** no analytics, trackers, embeds or ads; fonts are self hosted (`public/fonts`); exactly two cookies (session and XSRF). A visitor's browser, and since phone build 0.6.6 the app (`mobile/src/serviceWake.ts`), make a bare health request to the teammate services to wake them, because our server cannot (disclosed in the policies). The one exception is test payments (off by default): a parent who presses "Go to test payment" goes to PayMongo's own test page (disclosed in the policies). Adding anything that sends data elsewhere means changing the legal pages in the same commit.
- **Version control:** GitHub `Lando-ssd/tarabasa-ai-thesis` (public).
  - Render deploys ONLY `claude/admin-dashboard-approvals-62dcd0` (the "live branch"). Every push to it rebuilds and restarts the site.
  - Day to day work is on `mobile-app`; it has been merged (fast forward) into the live branch each time the owner said so. On 2026-11-18 both were at the same commit.
  - `main` is the old August state, far behind. Do not branch from it or clone it for work.
  - Other worktrees exist (`admin-dashboard-approvals-62dcd0`, `affectionate-mcclintock-6650cb`) and may hold unpushed work: check before claiming something is missing.
- **Windows PHP and HTTPS:** the local PHP needed a CA bundle (`F:\php\extras\ssl\cacert.pem`, set in `php.ini`) for outbound HTTPS. Never disable SSL verification. The production Dockerfile installs `ca-certificates` for the same reason.

## Run it, test it

```bash
php artisan serve --port=8123                      # website (launch.json: laravel-admin-test)
php artisan migrate                                # also needed after pulling new migrations
php artisan queue:work --queue=scoring,default     # background scoring and activity writing (without it the waiting page does the work after a delay)
php artisan db:seed --class=DemoAccountsSeeder     # local demo Teacher, Parent, child (password is in the seeder header; refuses on production)
php artisan testdata load                          # made-up data (config/test_data.php): 13 teachers, 21 classes, about 145 parents, 225 children with sample readings. The larger set ("more") is added on top, only for teachers not there yet. Accounts land in storage/app/private/test-accounts.txt; `testdata remove` deletes them. On the live site only if TEST_DATA=load with TEST_DATA_PASSWORD and TEST_DATA_PIN are set in the host
php -d memory_limit=1G artisan test                # full suite, 883 tests on 2026-11-20, takes about 190 s
cd mobile && npx tsc --noEmit                      # phone type check
cd mobile && npx expo start --web --port 8081      # phone app in the browser (needs mobile/.env.local with EXPO_PUBLIC_API_URL)
```

Tests write no log (`LOG_CHANNEL=null` in `phpunit.xml`). After editing `phpunit.xml`, re-run the suite: an XML comment may not contain a double hyphen.
Admin login locally: set `ADMIN_PASSWORD` (12+ characters) and run `php artisan admin:sync`.

Production start (`docker/entrypoint.sh`): `migrate --force`, `admin:sync`, a background `services:check`, one `default` queue worker, `SCORING_WORKERS` (default 2) `scoring` workers, then `php artisan serve --no-reload` with `PHP_CLI_SERVER_WORKERS=4`.
**`--no-reload` is required**: without it Laravel ignores the worker setting and runs ONE worker, and every slow request then fails Render's health check (this caused the 502s of 22 to 23 Oct 2026; `ServerStartupTest` pins it). The deploy log must NOT contain "Unable to respect the PHP_CLI_SERVER_WORKERS".

## Where the logic lives

- **Controllers are thin.** The rules live in `app/Services/*` and `app/Support/*`, and BOTH the website and the phone API call them, so the two cannot disagree. Examples: `LearnerReadingService`, `LearnerDiagnosticService`, `LearnerAuthService`, `AccountAuthService`, `TeacherClassService`, `TeacherActivityService`, `ParentChildService`, `PracticeGameService`, `DataErasureService`, `LearnerPinService`, `BadgeService`, `ReadingProgression`, `TeacherAlerts`. When adding a feature for both web and phone, put the rule in a service and call it from `Controllers/*` and `Controllers/Api/*`.
- **Every tunable number is in `config/`** and the public page reads it: `progression`, `activity_fit`, `reading`, `reading_words`, `practice_games`, `scoring`, `diagnostic` + `diagnostic_bank`, `syllable_method`, `sound_hunt`, `voice`, `payments`, `practice_sentences`, `teaching_path`, `badges` + `badge_icons`, `reading_goals`, `matatag_subdomains`, `legal`, `activity_levels`. The phone app is TypeScript and cannot read them; `PracticeGameRulesTest` fails if the phone's copies drift.
- **Background scoring:** the website's recordings are saved to a temporary file and scored by a worker (`BackgroundScoring`, `ScoreRecordingJob`, table `scoring_jobs`); the page polls `learner/scoring/{id}/status`. Phone scoring and the games' word checks still run inside the request, behind `LimitScoringWorkers` (2 at once, then a polite 503). The recording is deleted when scoring ends.
- **Activity generation** is a background request too (`ActivityGeneration`, `GenerateActivitiesJob`); one credit is charged only when activities are saved.
- **Middleware aliases** are in `bootstrap/app.php` (`admin`, `teacher.active`, `learner.diagnostic`, `learner.diagnostic.api`, `token.actor`, `scoring.slots`). Global: `CanonicalHost`, `RejectNestedQuery`, `SecurityHeaders`.
- **Phone sizes** all go through `s()` in `mobile/src/scale.ts`; spacing uses the `space[...]` ladder in `theme.ts`; tap targets never under 48dp; no emoji. See `mobile/HANDOVER.md`.

## Domain rules in force (each has tests; details and basis in `/how-it-works` and `docs/HISTORY.md`)

- **A class is known by its Section (owner's decision, 2026-11-29).** There is no "Class name" field: `TeacherClassService` stores the section in `classes.name`; what older classes were called is kept in `classes.former_name`.
- **One grade per class, no exception.** A Grade 1 class takes only Grade 1 children, and an activity can only be given to classes, groups and learners of its own grade (`GradeMatch`, `SchoolClass::acceptsGrade`). A teacher who handles several grades opens one class per grade. A DepEd "multigrade class" is deliberately NOT modelled. Adding a grade as an Active teacher is a REQUEST the Admin confirms (`GradeChangeService`).
- **Non-readers and readers never share a class (owner's rule, 2026-11-29).** `ClassLevel::mixRefusal`: a child whose first check did not get past letters (Phil-IRI Non-reader, rung 0) cannot be added or moved into a class that has a reader, and a reader cannot join a class of non-readers. Only a MEASURED level counts (an unchecked child may join any class). A later check that creates a mix only FLAGS the smaller group on the roster (`ReadingLevel::levelChecks`); nobody is moved automatically, and `TeacherPromotionService` does not check it. It replaces "a child who needs more support is always welcome". The adviser has not been asked for a basis. Tests: `ClassLevelTest`.
- **Adding a learner:** the teacher types only the last 5 characters of the Learner Code (`TB26-48293`; old `TB-XXXXX` codes still work) or scans the QR (it holds only the code, never the PIN). The window checks the code BEFORE Add (`TeacherClassService::check`); refusals are rate limited; the parents are told.
- **Taking a learner out of a class, and deleting a class (built 2026-11-25; website LIVE as `bd745b4`; the phone routes and screens are in 0.6.4 and were committed afterwards).** `TeacherClassService::removeLearner` (button "Remove from class" in the learner's window) and `::delete` (button "Delete class" in the class window); routes `classes.remove-learner` and `classes.destroy`, behind `teacher.active`. **Neither deletes a child**: the learner keeps the account, readings, level and family links, the guardians get a "Class Left" notice, and the Learner Code adds them again (same release as `TeacherPromotionService::release`; deleting a child stays with the guardians and the Admin, `DataErasureService`). An empty class is deleted with one confirm; a class WITH learners only when its section is typed (the "force": every learner is released first, then the class and its own assignments go; a focus group's assignments stay, a promotion record keeps the history and forgets the class). A class of a past school year is a locked record: no removal, no delete. What was given to a child directly stays on the child. The phone app has the same two actions (`DELETE /api/teacher/classes/{class}` and `.../learners/{learner}`, both calling the same service; `ClassDanger.tsx` sheets; the class and learner pages report `canDelete`, `deletion`, `canRemove`, so an older server just hides the buttons). Tests: `TeacherClassDeleteTest`, `TeacherClassDeleteApiTest`, and the cross-teacher cases in `AccessAuditTest`.
- **Reading levels, two vocabularies.** Stored: `learners.mastery_level` (Beginning/Developing/Proficient) and `reading_rung` (0 to 6). Teachers see Phil-IRI names (Non-reader, Frustration, Instructional, Independent, DepEd Order 14 s. 2018). Children and parents see four steps (Letter Explorer, Word Builder, Sentence Reader, Story Reader). One reading never moves a level: it takes three strong readings of at least two activities, one rung at a time; a move down needs two weak readings in a row (`ReadingProgression`, `config/progression.php`).
- **First reading check:** a curated, curriculum coded bank (`config/diagnostic_bank.php`, letters in `config/diagnostic.php`), NOT the generator. It starts where the Parent's description says the child is, not at the grade; at most 3 items; letters move up at 5 of 6; no score is shown to the child. Texts were written by the team and still need a Grade 1 and Grade 2 teacher's review.
- **Scoring fairness:** `SpeechNormalizer` (same sound words, numbers), `LetterNames` (letter names the recognizer writes as other words), `NotSure` (faintly heard words are left out). Reading-api's `constrain_vocabulary` was tested and REJECTED (it forgives real mistakes).
- **Mistake patterns** (`ErrorPatterns`, 10 kinds incl. the syllable method's "Longer words in pieces"), the word bank (`WordBank`), "can this child read it" (`ActivityFit`: too long cannot be assigned, no override), "write it for a class" (`GenerationBasis`), "did it help" (`ClassActivityOutcomes`). All rule based.
- **Practice Games are free play** (no points, streak or level): Balloon Pop, Word Train, Sentence Stars and Syllable Steps (all read aloud) and **Sound Hunt** (listen and tap, no microphone: which word rhymes, starts or ends like another, RL1PA-I-3, RL1PA-I-5, RL1PWS-I-3; `config/sound_hunt.php`, `App\Support\SoundHunt`). Sound Hunt says whole words only (a voice cannot say a single sound); Tara's voice is clips made once by `tools/make-voice-clips.py` into `public/audio/sound-hunt` (the owner runs it with their own Azure key, never given to Claude), with the device voice as backup (ranked: Philippine English, natural voices, women's names first; website `partials/speak.blade.php`, phone `mobile/src/speech.ts`). **Letter names** for Word Train come from ONE list, `config/voice.php` + `App\Support\LetterVoice` (the phone's `LETTER_NAMES` must equal it; a test checks): A is "eigh", never "ay" (a Philippine voice reads "ay" like "eye", so A and I sounded the same), chosen by reading and still to be checked by ear with `tools/voice-check.html`; the 26 letter clips are used only when ALL 26 exist. Word Builder and Letter Match were removed (old links redirect). The ten Games badges are earned through `game_plays`.
- **Demo checkout (built 2026-11-20 evening, `PAYMENTS_MODE=demo`, OFF unless set).** The no-account way to show payments: TaraBasa's OWN checkout page (`PaymentController::demo`, `demoStep`, `demoPay`; views `parent/payments/demo*.blade.php`) with Card, GCash and Maya, pretend money, nothing sent to anyone, no input box so a real card number can never be typed, and a demo only picker for the ending (Approved, Declined, Cancelled). Same `Payment` record (`provider = demo`, references `TB-D-...`), same history, and the unlock still comes ONLY from `PaymentService::applyPaid` (through `PaymentService::demoPay`). `PAYMENTS_MODE` is `off`, `demo` or `paymongo` (`PaymentService::mode()`; empty falls back to the old `PAYMENTS_ENABLED`, a typo means off). The legal pages were changed in the same commit (version 2026-11-20.2). The owner approved the preview ("A demo checkout inside TaraBasa") on 2026-11-20. It proves TaraBasa's screens and rules, NOT that PayMongo accepts anything: say "demo checkout with pretend money", never "payments work". **Since 2026-11-28 (phone 0.6.7):** the Activities list has no demo banner (the owner asked; the checkout pages still say pretend money), every activity opens a window or sheet (words once unlocked, this parent's receipt), and the PHONE app runs the same demo checkout (`POST /api/parent/repository/{listing}/pay`, `/api/parent/payments/{reference}/demo/pay`, `GET /api/parent/payments`; `mobile/src/parent/ActivityFlow.tsx`; `ParentActivityDetailTest`).
- **Test payments (built 2026-11-20, OFF by default, TEST MODE ONLY; `config/payments.php`, `PaymentService`, `PaymongoClient`, `PAYMENTS_MODE=paymongo`, the old `PAYMENTS_ENABLED=true` still works).** A parent unlocks a paid shared activity for one child by paying with pretend money on PayMongo's hosted test page (card, GCash, Maya; QR Ph left out because its test codes are REAL). **While the switch is on, `ParentRepositoryService::unlock` refuses a paid listing for the website AND the phone API; only `PaymentService::applyPaid` makes the unlock**, from a SIGNED provider message (`PaymongoSignature`, `POST /api/webhooks/paymongo`) or from asking the provider when the parent comes back; the page the parent returns to never unlocks. The provider gets only the price, the activity title and a reference (no name, email or learner code). A key that does not start with `sk_test_` is refused. The phone app takes no PayMongo payments (it has the demo checkout only, see above). Unconfirmed until a real test with a PayMongo test key (the retrieve call, the Maya method name, the real webhook body, the lowest amount): see `docs/HISTORY.md`, "Test payments". Never say "payments work": say "payments were tested in test mode". `tools/pretend-provider.py` only rehearses on one computer. The keys live only in the hosting settings; never read, paste or commit them.
- **Books for you (2026-12-01).** Six short stories on the child's Bookshelf (`config/library.php`, `App\Support\Library`, own grade and easier), read for fun with the device voice, nothing saved; written by Claude, no teacher has checked them. Sound Hunt shows Mulberry Symbols pictures (`public/images/sound-hunt/CREDITS.txt`, CC BY-SA 4.0, keep the credit) and the words after the answer. Every game fits one screen (`games/_game-fit.blade.php`; Sound Hunt has its own). Tests: `LibraryBookTest`, `SoundHuntGameTest`.
- **Repository notices (2026-12-01).** `RepositoryNotices` is the only place that writes them: the teacher is told when an activity is shared and when a parent gives it stars (first time or changed; never which parent or child, never the comment), and each parent is told under each child of that grade. Teachers read them under "Shared activities" in Alerts (website and phone), apart from learner messages; the menu number counts unread ones too. Tests: `RepositoryNoticesTest`.
- **Pending Teacher:** can sign in after confirming the email and can ask for activities with 2 free credits, but anything touching real students needs Admin approval. **Email must be confirmed before sign in** (`REQUIRE_VERIFIED_EMAIL`, default true). Admin has no self registration (one account, `ADMIN_PASSWORD` from the environment).
- **Privacy and consent:** recorded consent boxes (`consent_records`), self hosted fonts, no third parties, child photos stored in the database (`learner_photos`, private route, 404 for everyone not allowed), Teacher/Parent own photos (`user_photos`, private). Anyone can delete a child or an account in the app (`DataErasureService`; an Admin can for someone who cannot sign in). A forgotten child PIN is reset only by a linked guardian with their password (`LearnerPinService`; no easy PINs: `PinRules`, also at creation).
- **Time:** days, weeks and hours go through `LearnerClock` (Asia/Manila). `config/app.php` stays UTC.

## Design and UX rules

1. **Look in `docs/README.md`, then `docs/actor-prompts/`, before building any user facing flow.** Do not improvise login, registration or approval behaviour. Find the matching HTML prototype in `docs/design-reference-html/` before styling a screen.
2. **"Reference and enhance".** Use the prototype as the foundation and improve it (spacing, type, states, hover, transitions). Do not invent something unrelated. Where there is no prototype, be as ambitious as when enhancing one. A mic button and a label is not a finished screen for a 6 year old.
3. **Learner typography floor:** h1 at least 25px, body at least 16px (18px is used), the passage a child reads at least 19px (23px used) with line height 1.7. Smaller is a regression.
4. **Design tokens** are fixed: see the `:root` variables in `layouts/auth.blade.php` and `public/css/*-app.css`. Adults get calmer screens with a left menu (bottom bar on a phone); the Learner look is warmer.
5. **Windows, not scrolling, for Teachers:** every Teacher action opens in a window (a bottom sheet on a phone) and each screen should fit one laptop view.
6. **Build in small vertical slices** (migration, model, service, controller, route, view, test) and say what is done and what is deferred.
7. A page that is waiting for something slow must SAY it is working (waiting screens, "Still working", Send Again). Never leave a blank page or a 502.

## Traps that already cost time (do not repeat)

- `Parent` and `Class` are PHP reserved words: the models are `ParentAccount` (table `parents`) and `SchoolClass` (table `classes`). Never rename them.
- **Never edit a shipped migration.** Add a new one. Two migrations rewrite data (word bank, Repository listings) and some add unique indexes.
- `where('col', $x)` with `$x === null` becomes `IS NULL` and can match unrelated null rows (a real access bug, fixed once). Guard it.
- A column missing from `$fillable` is silently dropped by `create()/update()` (`claimed_at`, `timestamp`). Check the database after a write, not the return value.
- PHP's array `+` keeps the LEFT value for a repeated key: use `array_merge` when the right side must win (a real bug in the Parent API).
- A short, generic CSS class name can collide with another rule on the same page (`.sub`). Prefix new status classes (`st-`, `rv-`).
- `Http::fake` keeps the FIRST answer registered for a URL; register one fake that returns a changing value.
- An unnamed `Route::redirect` inside a named group takes the group prefix as its name: name it explicitly.
- A limit written `throttle:30,1` has NO counter of its own: all such addresses share one bucket per person (per network for a visitor), so unrelated requests answered 429. Always give a third part (`throttle:30,1,api-login`); `RateLimitSeparationTest` pins it.
- The activity writer's own 502 answers come and go: `GenerateActivitiesJob` asks up to three times (`activity_levels.write_tries`) and charges only when activities are saved.
- A phone recording must not be sent as an open file handle that is never closed (blocks deletion on Windows); read it into memory.
- Laravel `artisan serve` ignores `PHP_CLI_SERVER_WORKERS` without `--no-reload`. A Render service cannot wake another sleeping Render service; the visitor's browser does it.
- A browser tab that is hidden freezes `requestAnimationFrame` and CSS transitions (test panes report `document.hidden`), and `background-attachment: fixed` makes some screenshots stale. Verify by measuring the DOM, not by trusting one screenshot.
- Windows long paths break the Android build from the repo folder: build from a short path copy (`D:\tb`). See below.
- The Reading service, generator and recommender are free hosted and may be asleep: the first call can take a minute. Call sites must degrade, never crash.

## Phone app: build and release (Windows)

- Build tools live outside the repo: Java 17 in `D:\tools\jdk-17`, Gradle cache `D:\tools\gradle-home`, Android SDK in `%LOCALAPPDATA%\Android\Sdk`. `mobile/android-env.local.ps1` (untracked) sets them for one PowerShell window.
- Build from a plain copy in `D:\tb` (robocopy the source, `npm ci`, `npx expo prebuild`, then `gradlew assembleRelease -PreactNativeArchitectures=arm64-v8a`). About 15 to 50 minutes. If clang crashes for lack of memory, retry with fewer cores (`--max-workers=1`, `-Xmx1536m`, limit processor affinity).
- Output goes to `D:\tools\apk-out` (APK, `.sha256.txt`, tester pack zip). Check inside the file: package `com.tarabasaai.app`, versionName, the live address and no `localhost`. Bump `mobile/app.json` (version, versionCode) and `mobile/src/config.ts` (`APP_VERSION`) together and add a section to `mobile/HANDOVER.md`.
- Release signing for the store uses an upload key that is NOT in the repo (`mobile/plugins/with-upload-signing.js`, `mobile/PLAY-STORE-PLAN.md`). A new Play account needs 12 testers for 14 days before a public listing.
- Expo changes every SDK: read the versioned docs (`docs.expo.dev/versions/v57.0.0/`) before touching an Expo API, and trust `tsc --noEmit`.

## Honest limits and provisional decisions (full text in `docs/HISTORY.md`)

- **Activity generation is built around what the teammate's generator can do** (3 grouped competencies, 8 activity types, all 3 levels always written, no per learner word injection). The manuscript's `gameType` model was NOT built. The team and adviser must still accept this. (History: "PROVISIONAL, NOT FINAL, Activity Generation data model conflict".)
- **The cross-grade diagnostic gap is resolved** (the check follows the Parent's profile, a 7 rung ladder); the older note that said otherwise is marked superseded in the history.
- **The adaptive subdomain coverage is partial** (`config/matatag_subdomains.php`): the app can only measure what it has activities and scoring for (word accuracy, comprehension quiz). Needs per subdomain activities from the generator.
- **Reading-api has no password.** Ask BldZeuz. Also ask for a `levels` option on the generator.
- **Synthesized voices only.** Children's voices will make the recognizer write other words; extend `config/reading_words.php` from real recordings. The thresholds (not sure, heard share, move up, alert lines) were set without real recordings.
- **Drag and drop** between levels needs a mouse (touch uses the Move to menu). Uploaded photos live in the database (a base64 row, about 1 MB ceiling): fine for a class, not for thousands.
- **Deviations from the manuscript or actor prompts** (all deliberate): Parent sign up uses First/Middle initial/Last name (not "Full Name"); the Parent chooses a preset avatar and may upload a photo (not a random avatar), with a separate photo consent box; linking an existing child needs the child's PIN as well as the code; Teacher and Parent must confirm their email before the first sign in; the Vosk based reading service replaced Google Speech to Text (the manuscript text still needs this edit); the manuscript's Kotlin and SMS claims do not match what was built (the manuscript update pack lists them).
- **Legal:** nobody on the team is a lawyer. Open items are in `docs/legal/LEGAL-RISK-REGISTER.md` (NPC registration check, a short privacy impact assessment, a breach plan, written agreements with the hosts, a retention rule, a lawyer's reading of the Terms, whether earlier consenting parents must be told recordings now wait briefly in a temporary file).

## State on 2026-11-18

- Live branch and `mobile-app` are at the same commit; 821 tests pass; `composer audit` clean; the live site answers and the Render deploy log shows no worker warning and no "Instance failed" since 23 Oct.
- Render settings done: `PRIVACY_CONTACT_EMAIL`, `LEGAL_OPERATOR_DETAIL`, `LEGAL_ACCOUNTABLE_PERSON`, `API_CONSENT_REQUIRED=true`.
- Latest phone build: **0.6.4 (versionCode 24)** in `D:\tools\apk-out` (`TaraBasa-AI-0.6.4-test24.apk`, tester pack zip beside it): remove a learner from a class, delete a class, a first check that goes home when it is already done (on top of 0.6.3: Sound Hunt, the shared ranked voice, the letter names). Its new buttons need the new phone routes on the live server. NOT sent and not tried on a real phone. The one before it, 0.6.2 (`TaraBasa-AI-0.6.2-test22.apk`), was sent by the owner to the teammate; that real-phone test result is awaited (the owner will report, do not ask).
- 2026-11-19: **Sound Hunt** (the fifth Practice Game) is live on the website and the phone API (`f98c61d`, `cb9fed0`), 853 tests. Still only a person can do: listen with `tools/voice-check.html` (which spelling of A sounds right), run `python tools/make-voice-clips.py --sample` with their own Azure key and listen (A and I first), read Microsoft's terms for the audio before any clip ships (`docs/legal/LEGAL-RISK-REGISTER.md` O15), a Grade 1 teacher reads the word lists, a real phone test of 0.6.3.
- 2026-11-20: **Test payments** are BUILT LOCALLY (not committed, not live), switch off, migration `2026_11_20_000100`, legal version `2026-11-20`; the approval preview was approved by the owner ("if future changes, let's change again"). Open for the owner: read the new wording (and the adviser; a lawyer for the Terms), read PayMongo's terms, make the free PayMongo account, put the TEST key and webhook secret only in Render, make the webhook, do ONE real test, only then switch on. The owner's other open items (voice listening, Azure clips, real phone test of 0.6.3) are unchanged.
- Clean-up round (owner asked "clean the system and app so there are no errors"): step 1 (phpseclib advisory, class list names, easy PIN at creation), step A (dead files, route names, test logging), step B (this split of CLAUDE.md) and step C (routine package update: Laravel 13.43, Sanctum 4.5, Socialite 5.33, Guzzle 8.5, AWS SDK 3.404, PHPUnit 12.5.44; `composer.lock` only, every locked package still allows the production PHP 8.4, `composer audit` clean, 821 tests, real outbound HTTPS checked) are done. Proposed and waiting for the owner: D Pint code style (138 files, cosmetic, recommended to skip). Update packages again about every 3 months: `composer update`, `composer audit`, `composer why-not php 8.4.99` (must print "no installed package depending on php"), full tests, then push.
- Still to look at: Render Metrics Memory chart (512 MB limit, 3 queue workers) and a 7 day search of Render Logs for ERROR or Exception.
- Set aside by the owner for later: C: drive cleanup, three credential looking files in Downloads (delete or deactivate those keys), untracked clutter in the repo (`out.txt`, `preview/`, the `docs/manuscript-*` folders), the extra worktrees, `main` versus the long live branch name.
- Manuscript fixes sit with the writer (`docs/manuscript-update`, `docs/manuscript-review-v33`, `docs/manuscript-userguide`, `docs/manuscript-roadmap`).

## Where the old section names went

Code comments and docs cite these titles; search `docs/HISTORY.md` for the quoted words: "Mobile API layer" / "Mobile app, Part 1" (the phone API and the service extraction), "Mobile app, Part 2" (the Expo project and every phone round), "PROVISIONAL, NOT FINAL" (the Activity Generation conflict and the old diagnostic gap), "Real Badges" / "Slice 1: Real Badges", "How to switch hosts: Railway <-> Render + TiDB", "Syllable Steps", "Syllable method", "Sound Hunt and the letters voice", "Test payments", "Legal pages, consent records and no third parties", "The 502s explained", "Recordings are scored in the background", "Phone app: layout pass 2", "Smallest phone fit", "Phone app: the rest of the Teacher screens and the whole Parent side", "Known deviations from the manuscript / actor prompts", "Before pushing this round" (an old checklist, now mostly done).
