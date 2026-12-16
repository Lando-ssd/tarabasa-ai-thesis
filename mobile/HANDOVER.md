# TaraBasa AI mobile app: handover

React Native with Expo, Learner side only (Teacher, Parent and Admin stay on the website).
The phone app talks to the same Laravel server and database as the website through a small JSON API
(`routes/api.php`, Sanctum bearer tokens). It holds no secret keys: only a sign in token after login.

## 0.7.3 (versionCode 33), 16 December 2026

- **Name suffix** (Jr., Sr., II, III, IV) on sign up, Add child and My profile. Optional. The server keeps it at the end of the last name.
- **Less text on screens:** explanation paragraphs removed from the parent and teacher screens. Consent, payment, warnings and PIN rules stay.
- **Also changes with no new build:** the teacher's first reading check record takes its words from the server, so the corrected starting-step line shows in 0.7.2 too.
- No new package and no new permission. Built on the compiled native folder of 0.7.1 (only the version and the app code changed).
- Checked by type check. **Not yet tried on a real phone.**

## 0.7.2 (versionCode 32), 16 December 2026

- **Child:** "My words" (the words missed in readings, practised one at a time, three days to learn a word). Pictures on the story while listening and practising, on word cards after reading, and on the shelf. Child screens say one word or a few, with a speaker for the whole sentence.
- **Teacher:** change or remove a story's picture (502 Mulberry Symbols, type to search). A learner's screen lists their words and can remove one. The level the manual calls Frustration reads "Emerging". A school year left on the estimated dates is called an estimate.
- **Teacher's own photo or drawing on a story:** built in, but shown only when the server offers it, so it stays hidden until the website with this change is live.
- **Parent:** the child's words.
- **Games** use the teacher's class words and the parent's topics when the server sends them.
- **Works with the live website as it is today** (server version 6cce195): every newer server answer is optional in the app. Words the older server sends, such as "Frustration", still appear until the website is updated.
- No new package and no new permission. Built on the compiled native folder of 0.7.1 (only the version and the app code changed).
- Checked by type check. **Not yet tried on a real phone.**

## 0.7.1 (versionCode 31), 12 December 2026

A clean-up of what a real phone showed after 0.7.0 and what a second look at every screen found. No server change is needed. No new package.

- **A word is never broken in the middle.** On the phone the level tabs on the teacher's Activities screen (All, Easy, Medium, Hard) showed "Mediu m". The same tab control is used on the parent screens, My profile and the sign in steps. One word now stays on one line and shrinks a little before it would be cut; a label of several words may take two lines. The same rule now covers the badge names (the long word "Overachiever" was split on a narrow phone) and the child's own name at the top of Home (a name such as "Christian" or "Juan Carlos" was cut to "Christi" on a 360 wide phone).
- **Parent, Larger text.** The "most recent reading was flagged" banner put its button beside the sentence, which left the sentence a column about 100 wide and broke words apart ("nagkinah / anglan"). With a sentence, the button now sits under it (shared `Banner` in `teacher/kit.tsx`; a banner with only a heading, such as the teacher's Undo, is unchanged). The "Recent readings" heading and its "See all" link now wrap instead of squeezing the heading into three lines.
- **Password boxes.** A browser gave the box a width of its own and pushed the show-password eye off the screen at Larger text (`minWidth: 0`). Phones were not affected; the browser preview was.
- **Not changed on purpose:** the 43 point height of the flame and star pills on Home (the finger target is 48 through `hitSlop`, as designed), the horizontal strips of filter chips in Alerts and the child picker (they scroll by design).
- Checked in the browser version at 360 by 800 and 320 by 640 against a local server with demo accounts (learner, teacher, parent, Cebuano with Larger text, the first check screens from the developer gallery), by type check, and by a script that looks for words split across lines, clipped text, sideways overflow and small tap targets. **The shrink-to-fit lines (the level tabs, the badge names, the child's name on Home) only work on a phone, not in the browser. An Android emulator was built and started three times on the owner's computer, but it ran out of memory before the app could be opened, so these three lines were NOT seen working on any Android screen. They use the same `adjustsFontSizeToFit` pattern that `TabBar.tsx`, `BalloonPop.tsx` and the stat tile already ship, but they need a real phone.**

## 0.7.0 (versionCode 30), 8 December 2026

- **Teacher:** activities are written by grade and the credits number matches the plan; the school year's first and last day are typed; "Archive class" with Restore replaces "Delete class"; a learner's screen has "How it was worked out" (the first reading check record, same numbers as the website, from `app/Support/CheckRecord.php`).
- **Parent:** language (English, Filipino, Cebuano) and text size; "Why this step"; archive instead of delete.
- **Learner:** the first reading check now asks the story's questions after the child reads (one at a time, may look back, which is noted); the speaker button reads only the instruction, never the story or the words being checked.
- **Needs the live server.** The story questions work with the live server of 8 December. The teacher's record button stays hidden until the server change that sends the record is live.
- Checked in the browser version of the app against a local server with demo accounts, and by type check. **Not yet tried on a real phone.**

## 0.6.9 (versionCode 29), 1 December 2026

Sound Hunt shows a picture on every card (SVG from the live server, `react-native-svg`) and the words after answering, and fits the screen. "Books for you" on the Shelf (six stories, Read to me, nothing saved, `LibraryBook.tsx`). Teachers see "Shared activities" in Alerts and on Home; parents see the new shared activity notice. The other four games are unchanged. Gradle build only, no new dependency. Checked in the browser version and by type check; not yet tried on a real phone.

## Where things are
| What | Where |
|---|---|
| Phone app code | `mobile/` (this folder) |
| Phone API (server side) | `routes/api.php`, `app/Http/Controllers/Api/`, tests in `tests/Feature/MobileApiTest.php` |
| The numbers on Home, shared with the website | `app/Support/LearnerHome.php` |
| Full project notes | `docs/HISTORY.md`, section "Mobile app, Part 2" |

## Run it (browser preview, no phone needed)
1. Install Node 22 and run `npm install` inside `mobile/`.
2. Create `mobile/.env.local` with one line: `EXPO_PUBLIC_API_URL=https://tarabasa-ai.onrender.com`
   (or `http://localhost:8123` if you run the Laravel server on your own computer).
3. Run `npx expo start --web` and open http://localhost:8081.
The browser preview checks sign in and the server calls. It cannot check a real phone's microphone or camera.

## Run it on a phone
- Quick look: install **Expo Go** on the phone and run `npx expo start`, then scan the QR code (same Wi-Fi).
  Expo's current docs say the iPhone version of Expo Go needs a paid Apple account. Android does not.
- Real test file (APK): see below. This is what we send a tester.

## Build an Android APK (Windows)
Needs Java 17 and the Android SDK (Android Studio brings both). Copy `android-env.local.ps1` from a teammate or
write your own: it only sets `JAVA_HOME`, `ANDROID_HOME` and `GRADLE_USER_HOME` for one PowerShell window.
```
. .\android-env.local.ps1
$env:EXPO_PUBLIC_API_URL = 'https://tarabasa-ai.onrender.com'
npx expo prebuild --platform android --no-install
cd android
.\gradlew.bat assembleRelease -PreactNativeArchitectures=arm64-v8a --no-daemon
```
The file is `android/app/build/outputs/apk/release/app-release.apk`. The first build downloads several GB and takes
about 30 minutes; later builds are much faster. `android/` is generated and is not committed.

**Windows long paths.** If the build stops with `ninja: error: Stat(... safeareacontext ...)`, the folder is too deep for
Windows (260 characters). Do not change a Windows setting and do not use `subst` (Node resolves the drive back to the long
path and the build fails with "different roots"). Build from a plain copy in a short folder instead:
`robocopy mobile D:\tb /E /XD node_modules android .expo`, then in `D:\tb`: `npm ci`, delete `.env.local` (it points at
localhost), set `EXPO_PUBLIC_API_URL`, run the prebuild and Gradle commands above. This was needed for
`react-native-safe-area-context` on 2026-10-12 (the 0.2.0 APK was built that way, about 16 minutes).
App id: `com.tarabasaai.app`. The release build is signed with the debug key (fine for tests, not for a store).

## Rules the team agreed (they live in the Claude notes, so they are written here too)
- Show a design preview and get it approved BEFORE building new screens.
- No emoji and no dashes in app text. Plain, warm wording for children. Respectful tone to adults.
- Never call the app a "trained AI". It is rule based and says so. There is no dataset to train on.
- Every feature needs a basis (MATATAG curriculum codes, Phil-IRI, DepEd Orders, or a cited study).
- Never put a secret in git. Never use a real child's name or photo for tests.
- One grade per class, no exception (the website enforces it).
- Do not push to the branch Render deploys (`claude/admin-dashboard-approvals-62dcd0`) without agreeing first.
  Work on a separate branch.

## The screens (version 0.3.0; the first screens were built 2026-10-12 from the approved design preview)
One colour for every child (the website's blue or pink choice is not used on the phone). A white page, a light blue
panel, clay orange buttons, Tara and the star animations from the website, Phosphor icons from the website's sprite.
Sized for a phone: every tap target is at least 48dp (main buttons 56dp), the main action sits at the bottom where the
thumb is, content keeps clear of the notch and the gesture bar, scrolls on a short phone, and stays a readable 560dp
column on a tablet. Fonts are bundled (Baloo 2, Barlow Semi Condensed, Lexend), so text shows without internet.

| Screen | File | Notes |
|---|---|---|
| Sign in (Scan my card, or type the code, then the PIN) | `src/SignIn.tsx`, `src/CardScanner.tsx` | the card holds the code only; the check digit is verified on the phone |
| First reading check | `src/FirstCheck.tsx` | intro, up to 3 items (letters or words), "Great job" between, level and badges at the end |
| Home | `src/Home.tsx` | reading path, days in a row, points, weekly goal ring, week chart, log out |
| Read (list, story, results) | `src/ReadList.tsx`, `src/Story.tsx`, `src/Results.tsx` | Listen, two free practice tries, the real reading, the quiz for comprehension stories |
| Badges | `src/Badges.tsx` | all 100 by group, tap for details |
| Shelf (My Shelf) | `src/Shelf.tsx`, `src/Reread.tsx` | stories really read, times and last day; a free re-read (unscored, nothing saved, no limit on tries) |
| Warm-up and silence check | `src/WarmUp.tsx`, `src/MicButton.tsx`, `src/LevelBar.tsx`, `src/recording.ts` | see below |
| Games (hub, Balloon Pop, Word Train, Sentence Stars) | `src/Games.tsx`, `src/BalloonPop.tsx`, `src/WordTrain.tsx`, `src/SentenceStars.tsx`, `src/ReadGame.tsx`, `src/SayWord.tsx`, `src/SayText.tsx`, `src/gameKit.tsx` | see "Practice Games" |
| Bottom bar, back button | `src/Main.tsx` | five places; the bar hides while reading; Android back goes back one step, then Home |
| Shared pieces | `src/ui.tsx`, `src/theme.ts`, `src/Feedback.tsx`, `src/ReadingScene.tsx`, `src/MicButton.tsx`, `src/WordReview.tsx`, `src/Waiting.tsx` | |

Developer tool, phone frame: in the browser preview (`http://localhost:8081`) a wide window shows the app inside a drawn phone with
buttons for a small (360x640), common (390x844) and large (412x915) phone and a tablet, so the real screen size is clear
(`src/PhoneFrame.tsx`; `?frame=off` turns it off; a narrow window or a phone shows the app directly).

Developer tool, gallery: in the browser preview open `http://localhost:8081/#gallery=results` (also `home`, `badges`,
`check-intro`, `check-letters`, `check-next`, `check-unclear`, `check-done`, `practice`, `quiz`, `waiting`, `failed`,
`crash`, `soon`) to see one screen with sample data at any phone size (`src/devGallery.tsx`, never in a phone build).

App icon and splash are made from the website's real logo by `node tools/make-icons.cjs` (it cuts the owl out of the
blue tile). Icons are drawn from `src/iconPaths.ts`, generated by `node tools/make-icon-paths.cjs` from
`public/icons/badges.svg`; run it again if the website adds an icon.

## Silence check and warm-up (2026-10-12, second round)
- **Before a recording is sent** (every reading screen) the phone checks it with the recorder's own level (`isMeteringEnabled`,
  read ten times a second): under 1 second is "very short", and a recording whose loudest moment never reached -45 dB is
  "we did not hear anything". Nothing is sent in either case; a calm note appears under the microphone and it is ready again at
  once. With no level at all the recording is allowed through (the server still catches silence), so a missing meter can never stop a
  child. The numbers are in `src/recording.ts` (checked by `node --experimental-strip-types tools/test-recording.mjs`). They were set
  from how the values behave (Android reports the loudest moment since the last reading, the browser and iOS an average), NOT from a
  real child on a real phone: if the phone test finds a false "we did not hear anything", change `SILENT_DB` first.
- **Warm-up** before the very first item of the first check: say one easy word ("sun", or "A a" when the check starts on letters),
  with a live voice meter, and hear "I heard you! Your microphone works." The level is measured on the phone, nothing is recorded for
  scoring or sent. It listens up to 4 seconds and stops by itself after a few readings of a voice. "Skip This Part" is always there.
  Same idea and wording as the website's warm-up.

## Practice Games (2026-10-12, third round)
Same rules as the website, and the same server logic (`app/Services/PracticeGameService.php`, shared by the website's
`GameController` and the phone API). Free play: no points, no streak, no level change.
- **Every game is reading out loud.** Word Builder (tap letters to spell) and Letter Match (match cards) were removed: they were not
  reading. The three games now are **Balloon Pop** (five balloons, three marked in turn, say the word to pop it), **Word Train** (a
  train of cars; read the whole row of words, or letters for a child still on the letters step, to make it roll) and **Sentence
  Stars** (read a sentence to catch a star). Three levels each. The level a game STARTS at comes from the child's step on the reading
  path (letters and first words: 1, short and longer sentences: 2, stories: 3), not their grade; a round with two or more things read
  right the first time climbs one level; up to 3 rounds, or one round once on level 3. A finished game reports once
  (`POST /api/learner/games/{game}/finish`, `game_plays`), and that is what earns the ten Games badges (renamed for the new games;
  the codes are unchanged). The report can never break a game: if it fails the child just sees no new badge.
- **What a game offers is adaptive, from data the app already has:** the child's own missed words first, then words that practise
  their main kind of mistake, then the level's list (`GET /api/learner/games/words` for Balloon Pop, `/games/train` for Word Train,
  `/games/sentences` for Sentence Stars, where a sentence containing a word the child misses is "preferred"). The game the hub marks
  "Recommended" follows the same signals (`GET /api/learner/games`: `recommended` and `reason`).
- **Reading a row or a sentence** (`SayText.tsx`, the shared loop is `ReadGame.tsx`): one recording that stops by itself when the child
  pauses (or on a tap of the check mark), a little under two seconds a word, never more than 18 seconds. The phone first checks that a
  voice was heard (nothing is sent and no try is used if not), then the clip goes to `POST /api/learner/games/check-text` with the
  words asked and the kind (`row`, `letters`, `sentence`), which answers `heard`, `again` or `unavailable` (never "wrong") plus which
  of the words asked were heard, and keeps nothing. "Heard" needs about two thirds of the words. The words that were heard are shown
  in green and the rest are asked again; after two tries the game moves on anyway. `unavailable` (blocked or missing microphone,
  service unreachable) turns the game into an "I read it!" button so it can always be played. Balloon Pop still uses the one word
  `check-word` call (`SayWord.tsx`).
- **Sounds** are the website's three Mixkit free licence files (`assets/sounds`); a wrong match is played quietly on purpose.
- **Browser preview results (not a real phone):** all three games were played to the finish against the local server with a
  synthetic microphone: levels climbed 1 to 3, the finish report wrote `game_plays` rows and returned real badges, a silent
  microphone sent nothing, "again" twice popped the balloon anyway, "unavailable" switched to tap-to-pop. Layout was checked at
  390x844 and 360x640 (the short phone moves "Hear the word" beside the word so all five balloons stay in view).
- **NOT proven yet (a real phone shows it):** the phone's own read-aloud voice for words and letters (`expo-speech`), the game sounds on
  a device, saying a word with a real child's voice, and how long a word check takes on mobile data (about 10 s against the live
  reading service when it is awake, up to a minute and a half when it is asleep).

## Status (2026-10-12)
Done: everything in the table above, tested in the browser preview against the local server with the live reading
service (sign in, the first reading check including letters, a real scored reading, Home and Badges updating) and with
sample data at 360x640, 393x852 and 768x1024. The phone API gained badge icons and groups, a safe new-badges list, and
a "for later" mark on stories (tests in `tests/Feature/MobileApiTest.php`, 18 passing; whole suite 343).
NOT proven yet (needs a real phone): the microphone and the m4a upload, the camera card scan, the phone's own read
aloud voice, timing on mobile data, and children's voices. The browser preview cannot test those.
## Version 0.3.1 (2026-10-12 night): store preparation, no new screens
Four things that do not depend on the phone test, so the teammate's report on 0.3.0 is not wasted:
- **Recordings are deleted from the phone** (`src/recordingFiles.ts`): after the server answers (`api.uploadAudio`), when a recording
  was too quiet to send (`MicButton`), after the warm-up (`WarmUp`), and a sweep of the app's cache when the app opens and at log out
  (`App.tsx`). A send that FAILS keeps its file so "Send Again" works. Uses `expo-file-system` (now a direct dependency). The website
  privacy page says so. NOT proven on a real phone (the browser preview has no files); check the cache is empty after a reading.
- **Unused permissions are removed** (`android.blockedPermissions` in `app.json`): draw over other apps, biometrics, fingerprint,
  external storage. The release file went from 15 permissions to 10 (checked with `aapt2`). Kept on purpose until a phone test shows
  sounds still play without them: `FOREGROUND_SERVICE` and `FOREGROUND_SERVICE_MEDIA_PLAYBACK` (Play asks developers to justify them).
- **Error screen** (`src/ErrorBoundary.tsx`, around the whole app): a crash shows "Oops! Tara got mixed up" and a Start Again button
  instead of a white page. Look at it in the browser preview at `http://localhost:8081/#gallery=crash`.
- **Upload key plumbing for Google Play** (`plugins/with-upload-signing.js`, an Expo config plugin applied on every `expo prebuild`).
  With no key, nothing changes (test APKs are still debug signed). With four Gradle properties set (`TARABASA_UPLOAD_STORE_FILE`,
  `..._STORE_PASSWORD`, `..._KEY_ALIAS`, `..._KEY_PASSWORD`, put in `D:\tools\gradle-home\gradle.properties`, NEVER in the project) a
  release build is signed with that key, and `gradlew bundleRelease` makes the `.aab` Google wants. `bundleRelease` WITHOUT the key stops
  with a clear message (tested). Tested with a throwaway key: a 30.7 MB bundle signed by that key (the key was deleted afterwards).
  The real upload key is not made yet: see `PLAY-STORE-PLAN.md` section 5 (the account owner should keep the file and password safe).
- **Files:** `D:\tools\apk-out\TaraBasa-AI-0.3.1-test5.apk` (43.9 MB, arm64 only, version 0.3.1, versionCode 5, SHA-256
  `870da01ee4bfebf88bc4d9da8c6f16d35c91b6959877cbb92fceb4cfec572118`, built from a copy in `D:\tb`). Checked inside: live address,
  no localhost, the new screens, and the three game sounds. The teammate may still be testing 0.3.0 (`...-0.3.0-test4.apk`): wait for
  that report before sending 0.3.1. Older files (0.1.x, 0.2.0-test3) lack screens: do not send them.

## Version 0.3.2 (2026-10-13): the reading path, the flying owl, the crash screen's two line title
- **Files:** `D:\tools\apk-out\TaraBasa-AI-0.3.2-test6.apk` (41.9 MiB, arm64 only, version 0.3.2, versionCode 6, SHA-256
  `11b9580559566d4fa2a4f7d1edc31dc2f110b03916a5a4f7cfc7a755975463bd`, built from a copy in `D:\tb` in 13 min 46 s, prebuild cleared and
  recreated `android/`). Checked inside: live address present, no `127.0.0.1` or emulator address (the one word "localhost" in the bundle is a
  string inside React's own code, not an address the app calls), the crash screen text, START READING, the `Owl Bird` animation, the three
  game sounds, 10 permissions (same as 0.3.1), no signing key used (debug key, fine for tests).
- **Needs the live server to have `pathProgress`** to show the ring and "1 of 3". `mobile-app` was merged into the live branch again on
  2026-10-13 (merge commit `ed5c5c6`, clean merge, full suite 356 passing, fast-forward push), so the live code has it. NOT yet confirmed
  against the running site: that needs a login as the test child (the phone works without the field, it just leaves the ring out).
- Still not proven on a real phone: everything listed in the 0.3.1 section above, plus how the flying owl looks and performs on Android.

## Reading path redesign (2026-10-12 night; PUSHED as 6175976 and 7097c65; in the 0.3.2 APK)
The owner shared two screenshots of a language app's winding lesson path and asked for the same kind of path on Home, in TaraBasa's own
colours, fonts and layout rules. Built as `src/ReadingPath.tsx` (replaces the plain list on Home):
- A blue banner "STEP 2 OF 4 / Word Builder / Sound out and read words", then the four steps as round buttons on an S shaped trail: steps already
  left behind are green with a bold check, the child's own step is the orange star with a ring that fills one segment per great reading counted
  (3 needed, `config/progression.php`), steps ahead are grey with a lock and the last is a trophy. Small dots join the buttons (green once passed).
- Under the child's own step an orange card: the skill ("Sounding Out Words"), "1 of 3 great readings so far", "Read 2 more really well to grow.",
  and one big START READING button (this replaced Home's old separate button). Beside the child's own step flies the SAME flapping owl the website's
  road uses (`assets/animations/owl-bird.json`, copied from `public/animations/learner/owl-bird.json`), hovering up and down a little; the owner asked for the
  flying bird instead of a still picture of the owl's head. The star breathes gently unless the phone is set to reduce motion. At the top step the ring turns gold and the card says "You are a Story Reader".
- Real data: `GET /api/learner/dashboard` now also returns `pathProgress {have, need, atTop}` (`LearnerApiController::pathProgress`, from
  `ReadingProgression::progress`, read only; 2 new tests, `MobileApiTest` 29 passing). The phone treats it as optional, so the older live server
  (no `pathProgress` yet) still works: the ring and the count are simply left out.
- On a short phone Home scrolls once, as it opens, just far enough to show the Start button (`Screen` got an optional `scrollRef`).
- Gallery pictures of every step: `#gallery=path-1` ... `#gallery=path-4`. Checked at 390x844 and 360x640 and with the live local server.
- NOT done: the website's Home already has its own road; it was not changed. The 0.3.2 APK (see above) has it.

## Version 0.4.0 (2026-10-13): layout rescaled to the approved preview, read-aloud games
- **File:** `D:\tools\apk-out\TaraBasa-AI-0.4.0-test7.apk` (41.9 MiB, arm64 only, versionCode 7, SHA-256
  `e084fb3092ef239af06b3b76ee7089be5735ca51be0512239db6ac4e50c9cc82`, built from `D:\tb` in 10.6 min, prebuild cleaned). Checked inside: the live
  address is present, no localhost or emulator address, Word Train, Sentence Stars and the new games calls are present, Word Builder and
  Letter Match are gone, 10 permissions (same as 0.3.x). NOT sent to anyone yet, and nothing in it has been proven on a real phone.
- Send this one, not 0.3.x: the Games calls changed, so older builds cannot play the new games. The server side is already live (merged into
  the live branch as `9876f5c`).

## Version 0.4.1 (2026-10-14): the layout pass 2 fixes
- **File:** `D:/tools/apk-out/TaraBasa-AI-0.4.1-test8.apk` (41.9 MiB, arm64 only, versionCode 8, SHA-256
  `4cea7652b33680c3536a32e8b496f6ad652cde9094b595c229ebae0624663058`, built from `D:	b` in about 12 minutes). It carries the layout pass
  (see docs/HISTORY.md "Phone app: layout pass 2 and the hosted preview"): the spacing ladder, tap targets never under 48dp, the six letter tiles
  three to a row, the warm-up, "Your turn" and Balloon Pop fitting common phones, a thin line above a pinned button only when the page scrolls.
- **Checked inside:** versionName 0.4.1 / versionCode 8; the same 10 permissions as 0.4.0; the live address is present; Word Train, Sentence
  Stars and the check-text call are present; Letter Match, the emulator address and ALL of the preview's sample data (sample child code, sample
  story, the sample-data server) are absent. NOT sent to anyone yet, and nothing in it has been proven on a real phone.
- **Two build notes.** (1) The first build of the day stopped halfway through Gradle with exit code 4 and no error text: the computer had only
  about 1 GB of free memory (8 GB total, other programs open). The same build then finished on a plain retry. If it happens again, close other
  programs first and retry. (2) The first finished build still had the preview's sample-data server inside the bundle, because the line that loads
  it checked the demo flag BEFORE the platform, so the bundler could not drop it. It never ran (demo mode is off in a phone build), but it
  was removed anyway by putting the platform check first (`App.tsx`); the 0.4.1 file above is the second, clean build and replaced the first.
- Send this one, not 0.4.0 or older: it is the only one with the layout fixes. The server side is unchanged and already live.
  (Superseded by 0.4.2 below, which adds the smallest phone fit on top.)

## Version 0.4.2 (2026-10-14): the smallest phone fit
- **File:** `D:/tools/apk-out/TaraBasa-AI-0.4.2-test9.apk` (41.9 MiB, arm64 only, versionCode 9, SHA-256
  `4a2a53bd0681715fe031d5e2e49d021f00bdf2b8cab2e9080d892bd329ab4141`, built from `D:	b` in 14.1 minutes on the first try, with only
  about 1 GB of free memory). It carries everything in 0.4.1 plus the smallest phone fit (docs/HISTORY.md "Smallest phone fit"): the quiz one
  question at a time, the warm-up "quiet" state, "Your turn" and Balloon Pop fitting a 360x640 phone, and the first check's six letter
  tiles three to a row on every width.
- **Checked inside:** versionName 0.4.2 / versionCode 9; the same 10 permissions as 0.4.0 and 0.4.1; the live address is present and the
  emulator address and all of the preview's sample data (sample child code, sample story, the sample-data server) are absent; the quiz
  text ("Question", "Next Question"), Word Train and Sentence Stars are present; Letter Match is absent. The word "localhost" appears once
  but it is a library string, not the server address. NOT sent to anyone yet, and nothing in it has been proven on a real phone.
- Send this one, not 0.4.1 or older: it is the latest. The server side is unchanged and already live.

## Version 0.5.0 (2026-10-15): the Teacher and Parent screens
- **File:** `D:/tools/apk-out/TaraBasa-AI-0.5.0-test10.apk` (42.1 MiB, arm64 only, versionCode 10, SHA-256
  `71eb982a952ce3047c00b23902a9c8848bfab81a062c6e203f013cd00a9889d6`, built from `D:	b` in 17 min 37 s). It carries everything in 0.4.2 plus the
  whole Teacher app (Home, Classes with camera scan, Activities review with level buttons, Generate for a class, Alerts, More with Analytics,
  Promotions and My profile) and the whole Parent app (Home, Children with the QR card, add a child in five steps, link a child with code and
  PIN, Progress, Activities with unlock and rating, Alerts, profile). See docs/HISTORY.md "Phone app: the rest of the Teacher screens and the whole
  Parent side". Source: branch `mobile-app`, commit `1470694` (the APK was built from exactly that code).
- **Checked inside:** versionName 0.5.0 / versionCode 10; the same 10 permissions as 0.4.x; the live address is present and `localhost:8123` and
  the emulator address are absent; the Teacher and Parent texts and their API paths are present ("Write new activities", "Add my child",
  "Link this child", "Practise at home", `api/parent/home`, `api/teacher/alerts`).
- **It cannot use the Teacher or Parent screens against the live server yet.** The live server does not have the new `/api/teacher/*` and
  `/api/parent/*` routes until `mobile-app` is merged into the live branch and deployed (needs the owner's yes). The Learner screens still work.
  Not sent to anyone, and nothing in it has been proven on a real phone. Test with `PHONE-TEST-CHECKLIST-TEACHER-PARENT.md`.

## Version 0.5.1 (2026-10-15 night): move a learner, school years
- **File:** `D:/tools/apk-out/TaraBasa-AI-0.5.1-test11.apk` (42.1 MiB, arm64 only, versionCode 11, SHA-256
  `22176b513c17a0006aca11aaa6a858978b2edc239963c5870e5ca396325e369f`, built from `D:\tb` in 17 min 33 s). It is 0.5.0 plus the Move card at the end of a
  learner's page and the school year chips on Classes (a past year is read only). Source: branch `mobile-app`, commits `baec273` (the feature) and `89f39dd`
  (the demo seeder; not in the app). **Send this one, not 0.5.0.** The tester pack is `D:/tools/apk-out/TaraBasa-0.5.1-tester-pack.zip` (the APK, its checksum,
  a start page and the two checklists).
- **Checked inside:** versionName 0.5.1 / versionCode 11; the same 10 permissions as 0.4.x and 0.5.0; the live address is present and `localhost:8123` and
  the emulator address are absent; "Move to another", "School year", "This is a past school year" and the Teacher and Parent texts are present.
- **Server side:** the live server answered 401 for `/api/teacher/home` and `/api/parent/home` on 2026-10-15 night (the Teacher and Parent routes ARE live: the
  0.5.0 note above that says they are not was true only until the merge `10cc745`), but 404 for the new move route. So until `mobile-app` is merged into the live
  branch again, the Move card and the year chips simply do not appear against the live server: the phone reads `years`, `canMove` and `moveTargets` as optional on
  purpose (an older server cannot crash the Classes tab). Merge on the owner's word to switch them on.
- **Not sent to anyone yet, and nothing in it has been proven on a real phone.**

## Version 0.5.2 (2026-10-16): a new PIN for a child who forgot theirs
- **File:** `D:/tools/apk-out/TaraBasa-AI-0.5.2-test12.apk` (42.2 MiB, arm64 only, versionCode 12, SHA-256 `6e83a84f0edb140df24df0eefe9a5dfd8497072c5dccbd94ddb1171f07fcc953`).
  It is 0.5.1 plus the Parent "New PIN" screen (Children, the child's card), the child's "Forgot my PIN?" help on the sign in
  screen, and the PIN alerts (a key icon on "PIN Locked" and "PIN Changed"). Source: branch `mobile-app`, commit `76631eb`.
  The tester pack is `D:/tools/apk-out/TaraBasa-0.5.2-tester-pack.zip` (the APK, its checksum, a start page and the two checklists;
  the Teacher and Parent checklist has the new step 5b under Parent). **Send this one, not 0.5.1.**
- **Server side:** the new PIN route is live on Render (merged to the live branch on 2026-10-15; `POST /api/parent/children/{id}/pin`
  answers 401 when not signed in), together with the move and school year routes, so every 0.5.2 feature works against the live server.
- **Not proven:** a real phone, the Android keyboard with the password and PIN fields, the big PIN digits on a small screen.

## Version 0.5.3 (2026-10-20): delete a child or account, the code check before Add, and grade requests
- **File:** `D:/tools/apk-out/TaraBasa-AI-0.5.3-test13.apk` (42.2 MiB, arm64 only, versionCode 13, SHA-256 `5b76bbc9b76c6d9a105282a6e83cfd24fbc4c052e509f40a2872411fe1101b43`,
  signed with the debug key, fine for tests). It is 0.5.2 plus: Parent "Remove" a child and "Delete my account" (Teacher and Parent), the Teacher's Add with a code that
  checks the code as it is typed (red note and a grey button for a child of another grade, green when it can be added), and the Teacher's Grades panel (asking the Admin for
  another grade, with a note, a waiting box with Cancel, and the Admin's answer). Source: branch `mobile-app`, commit `7eb0a86` (on top of `a200660`).
  The tester pack is `D:/tools/apk-out/TaraBasa-0.5.3-tester-pack.zip` (the APK, its checksum, START-HERE, and the two checklists, updated for the new steps). **Send this one.**
- **Checked inside the file:** versionCode 13 / versionName 0.5.3, zip intact, the bundle holds the live address and the new screens' strings, no localhost.
- **Server side:** all the routes it calls are live on Render since the merge of 2026-10-20 (`5fa2915`): `POST /api/teacher/classes/{id}/learners/check`, the grade request routes,
  and the delete routes. Checked: the check route answers 401 (not 404) when not signed in.
- **Build note:** the first run of the build script stopped on a harmless line (Gradle prints "NODE_ENV environment variable is required" to stderr and PowerShell 5.1 with
  `$ErrorActionPreference='Stop'` treats that as a failure). Gradle itself carried on and wrote the APK. Next time use `Continue` and check `$LASTEXITCODE`.
- **Not proven:** a real phone, the Android keyboard with the grade note box, the camera.

## Version 0.5.4 (2026-10-20 evening): the game Syllable Steps
- **File:** `D:/tools/apk-out/TaraBasa-AI-0.5.4-test14.apk` (42.2 MiB, arm64 only, versionCode 14, SHA-256 `5a3e2bffb2ac1dedf6e536d495f7c564e81edaf7cb5529e5ffc2ad5f22232f38`, signed with the debug key,
  fine for tests, built in 9.5 minutes from `D:\tb`). It is 0.5.3 plus the fourth Practice Game, **Syllable Steps** (`src/SyllableSteps.tsx`, the card in `Games.tsx`): the syllable method as a game, with the same rules and
  screen order as the website (four steps: tap each part and hear Tara say it four times, clap once for each part, tap the parts in order so the tiles glide together, then read a sentence with the word in it; only the sentence
  uses the microphone). Tara says every instruction out loud and the next thing to tap glows; a speaker button says it again. Source: branch `mobile-app`, commit `b381aad` (pushed, and merged into the live branch).
  The tester pack is `D:/tools/apk-out/TaraBasa-0.5.4-tester-pack.zip` (25.4 MB: the APK, its checksum, START-HERE and the two checklists; the Learner checklist's step 10 has the Syllable Steps steps). **Send this one.**
- **Checked inside the file:** versionCode 14 / versionName 0.5.4, arm64 only, zip readable (1570 entries), the bundle holds the live address and the new strings ("Syllable Steps", `api/learner/games/syllables`,
  `syllables=1`, "Hear Tara say it again"). The only "localhost" in the bundle is inside a library string, not an address the app calls.
- **The server part is LIVE (2026-10-20 night, merge `65a4b02`; checked: `GET /api/learner/games/syllables` and `GET /api/learner/games?syllables=1` answer 401, not 404, when not signed in).** The card appears only when the
  server's Games answer says `syllableSteps: true`, so a child on a word step or higher sees it with 0.5.4; a child still on the Letters step never does. An older build (0.5.3 and before) does not ask with `?syllables=1`, so it is never
  told to lead with a game it does not have. The website version has been live since `bed37ce`.
- **Tested:** in the browser preview with sample data and real presses (the hub card, all four steps, the out of order hint, three words, the climb to Level 2, three rounds to "All done"); step 4 was played with "I read it!"
  because the preview has no microphone. `tsc --noEmit` clean. Server tests: `SyllableStepsGameTest` (22).
- **Not proven:** a real phone, the real microphone in step 4, Tara's real phone voice saying parts such as "bas" and "ket", the glow ring and tile glide on a real screen, a small phone (360 by 640).

## Version 0.5.5 (2026-10-23): consent boxes, honest dots, legal links
- **File:** `D:/tools/apk-out/TaraBasa-AI-0.5.5-test15.apk` (42.2 MiB, arm64 only, versionCode 15, SHA-256 `4335accf5536b505f4ee46276cff242aa4fe4b8d53104880911af5a259e61c34`, signed with the debug key, fine for tests,
  built from `D:	b` with `expo prebuild --clean` and `assembleRelease`, about 25 minutes while other work ran). The tester pack is `D:/tools/apk-out/TaraBasa-0.5.5-tester-pack.zip` (25.4 MB: the APK, its checksum, START-HERE and the two checklists, with a
  "New in 0.5.5" part in each). **Send this one.**
- **What is new compared with 0.5.4:** the consent tick boxes in both sign ups, the add-a-child wizard (last step) and link; the Privacy, Terms and consent links on the child's sign in and in My profile; the note on Generate not to type a child's name; the
  first reading check shows no dots on item 1 and then one dot per item reached (the server rule that 5 of 6 letters moves a child on already applies to every build).
- **Checked inside the file:** package com.tarabasaai.app, versionCode 15 / versionName 0.5.5, arm64-v8a, 10 permissions, the bundle holds the live address and the new consent and legal strings, and no `http://localhost` address. `tsc --noEmit` is clean.
- **Server side:** the website now scores recordings in the background (committed locally as `a73c191`, NOT pushed when this was written). The phone still scores inside the request, now behind a limit of 2 at once: a third request at the same moment gets
  a 503 with the message "Many children are reading at the same moment. Please wait a few seconds and try again.", which the phone shows on its Send Again screen (the tester pack tells testers about it).
- **Set `API_CONSENT_REQUIRED=true` on Render only after every tester has 0.5.5**; until then the server accepts a sign up without the boxes.
- **Not proven:** a real phone, the real microphone, the consent screens on a small phone, the Android keyboard with the new boxes.

## Versions 0.5.7 and 0.5.8 (2026-10-23): a failed send, tappable stats, and sending the recording as bytes

- **0.5.7**: a quick network failure while sending a reading is retried by itself (two more tries, 3 s and 6 s apart; a timeout is never
  retried, so a reading cannot be scored twice); the failed-send screen ends with a small "Technical note"; "Confirm password" and
  "Confirm PIN" wording; the flame (days in a row) and the star (points) on Home open a card (`StatSheet.tsx`).
- **0.5.8**: a teammate's real-phone video (first reading check, Letters step) showed the send failing INSTANTLY (under half a
  second) with "We could not reach TaraBasa" on a phone that had just loaded the check from the server. That cannot be slow internet
  or a sleeping server, which would hold the request for seconds. It points at the phone's file upload: the old way gave React
  Native the file's address (`{ uri, name, type }`), and on Android a file it cannot open makes the request fail at once with a
  generic "Network request failed". That upload path had only ever been tested in the browser preview, never on a real phone.
  Now `uploadAudio` (in `src/api.ts`) reads the recording with expo-file-system and sends it as plain bytes first (method A,
  hand-built multipart in `src/multipart.ts`, a body of known length), and keeps the old way as the backup (method B). If the file is
  gone it says so plainly. The technical note now says what each method really reported, for example
  `A: TypeError: Network request failed after 0 s; B: ... after 0 s, recording 183204 bytes read`, so a screenshot names the cause.
- **Checked on a computer, not on a phone:** the multipart body parses back byte for byte (Node's own parser, 300 KB, awkward bytes,
  accents); a real local server accepted it and the live reading service answered; the browser preview still loads. **Not
  proven:** that this fixes the teammate's phone. If it still fails, the technical note is the next clue.
- APK: `D:\tools\apk-out\TaraBasa-AI-0.5.8-test18.apk` (built from `D:\tb`, gradle with `--max-workers=2` because of low memory).

## Version 0.5.9 (2026-10-23): a parent sees the child's own four steps

- **0.5.9** (0.5.8 plus this; 0.5.8 was never sent to anyone, use 0.5.9): the Parent screens used to show the system's own stored level
  (Beginning, Developing, Proficient) on the website and the school's Phil-IRI words on the phone. A parent now sees the same four steps their
  child sees on their Home: **Letter Explorer, Word Builder, Sentence Reader, Story Reader**, with a plain sentence. A child who has not done the
  first reading check shows "First check not done" (the level on their record is only a guess from the parent's answers). Teachers keep the
  Phil-IRI words. One helper decides it for every Parent screen: `App\Support\ParentInsights::step()` and `::level()`.
- **Where it shows:** the website's Children list, Home and Progress (and the "moved up to Sentence Reader" lines in the recent readings), the
  phone's Children, Home and Progress (`LevelPill` in `src/parent/kit.tsx`), and the alerts a parent receives (a parent's alert after a reading
  and after the first check now says "moved up to Story Reader" and "starts on the Word Builder step").
- **Older app builds** keep working: the server still sends `label` and `short`, now carrying the step name. A newer app talking to an older
  server falls back to what that server sends (no `stepNumber`), so it never shows an empty pill.
- A migration (`2026_10_23_000200_reword_old_parent_alerts`) rewords old alerts addressed to parents so they stop showing the old words; teachers'
  alerts are untouched.

## Version 0.6.8 (2026-11-29): the section is the class's name, and tiles that no longer cut words

- **Class name removed** (owner's decision): New class and Edit class ask for the Section only; cards, delete and move show it once. The app still sends `name` too, so it also works with a server that asks for it.
- **Reported from a real phone:** "Approve d" and "No ne" in the number tiles. Four tiles now sit two by two (`TileGrid` in `src/teacher/kit.tsx`), and a number shrinks to fit before it would break.
- Server changes that go with it (no app change needed): activity writing is asked again by itself when the writer answers 502; every request limit has its own counter, so a few sign ins on one Wi-Fi no longer make "create account" answer 429.
- APK: `D:\tools\apk-out\TaraBasa-AI-0.6.8-test28.apk`. **Not yet tried on a real phone.**

## Version 0.6.7 (2026-11-28): activities open, and the demo checkout in the app

- **Asked by the owner for the presentation:** activities could not be opened, and the app had no payment step to show.
- Tapping an activity opens it (`src/parent/ActivityFlow.tsx`): the words once unlocked for that child, a rating, and this parent's own receipt.
- A paid activity goes to the **demo checkout** inside the app (pretend money, Card, GCash or Maya, a demo picker for Approved, Declined or Cancelled, no box to type a number), then the result and the Payment history. Only the server unlocks, through the same `PaymentService` the website uses.
- **Needs the live server with the new routes** and `PAYMENTS_MODE=demo`. Against an older server the app shows the old behaviour (the server answers that paid activities are unlocked on the website).
- Checked in the browser version of the app against a local server with demo accounts (approved and declined). **Not yet tried on a real phone.**
- APK: `D:\tools\apk-out\TaraBasa-AI-0.6.7-test27.apk` (44,751,580 bytes, versionCode 27, SHA-256 `ff831be2f274a7eee1a6cf3ef370d44194ee8546fc4764fdd08234e954961c8a`), same permissions and signing key as 0.6.6, the new screens inside, the live addresses and no local one. The live server has the new routes since `00c4ff7`.

## Version 0.6.6 (2026-11-27): the phone wakes the reading checker itself

- **Reported from a real phone:** the first reading check failed with "The reading checker is waking up or busy right now (error 429)".
- **Cause:** the helper services sleep on free hosting after about 15 quiet minutes. The website wakes them from the visitor's browser; the app only asked our server, and a hosted server that calls a sleeping hosted service is refused (429) and does not wake it.
- **Fix (`src/serviceWake.ts`):** the phone asks each public health page itself, with no token, cookie or data: as the reading screens and games open, as the Generate screen opens, and it WAITS for the reading checker before sending a recording (up to 90 seconds, then it sends anyway). After a refused recording, Send Again asks afresh. The addresses are in `src/config.ts` and must match `.github/workflows/keep-awake.yml` (a test checks).
- The Privacy Policy and Terms say the app does this (legal version 2026-11-27). Those pages change on the website only when this is merged to the live branch. No server logic changed.
- APK: `D:\tools\apk-out\TaraBasa-AI-0.6.6-test26.apk` (44,736,116 bytes, versionCode 26, SHA-256 `6f7171d8b303f42dabbf6daa3ab0cd687ea369379638a169a72db949eeb63769`), same permissions and signing key as 0.6.5, the three health addresses and the live address inside, no local one. **Not yet tried on a real phone.**

## Version 0.6.5 (2026-11-27): the "Oops! Tara got mixed up" crash on real phones

- **Reported from a real phone on 0.6.4:** pressing Add a child, Generate activities, and a button in the first reading check showed the crash screen.
- **Cause:** the shared page layout (`Screen` in `src/ui.tsx`) read the phone's layout event inside a state updater (`setBox((b) => ... e.nativeEvent ...)`). React Native reuses event objects and clears `nativeEvent` as soon as the handler returns; when another update was already waiting, the updater ran later, read `null`, and the whole screen crashed. A browser keeps the event, so every browser preview passed. The line dated from the layout pass of 2026-10-13 (`b2dc74f`), so earlier builds had it too.
- **Fix:** the height is read inside the handler, then passed to the updater; an unchanged value no longer redraws. Rule for later: **never read an event inside a state updater, a timer or after an `await`; copy the value first.**
- This build changes only that, plus the version number. No server change is needed.
- APK: `D:\tools\apk-out\TaraBasa-AI-0.6.5-test25.apk` (44,732,244 bytes, versionCode 25, SHA-256 `8a5705422389091f6d533c90dc3c2a7a479c99918ee111bd40665f093e0f21bd`), checked inside: package, version, arm64, same permissions and signing key as 0.6.4, the live address and no local one. Built from the 0.6.4 build folder with Gradle only (12 minutes). **The fix has not yet been confirmed on the real phone.**

## Version 0.6.4 (2026-11-25): take a learner out of a class, delete a class, and a first check that goes home when it is already done

- **0.6.4** (0.6.3 plus this; send 0.6.4): (1) **Remove from class** (`src/teacher/LearnerScreen.tsx`, `src/teacher/ClassDanger.tsx`): at the end of a learner's page a card "Take (name) out of this class" opens a sheet that says the child is NOT deleted (account, readings and level stay, the parents are told, what was given to the class stops reaching them, what was given to the child directly stays, the Learner Code adds them again). Nothing happens until the red "Take out of class" button. The app then goes back to the class and shows the server's sentence. (2) **Delete class** (`src/teacher/ClassScreen.tsx`, same file): a "Delete class" button at the very end of the Learners tab opens a sheet with the counts the SERVER works out (learners released, activities no longer listed). An empty class needs no typing; a class with learners needs its name typed (capital letters and spaces do not matter, the server checks again) and the name box sits above the buttons so a short phone never hides it. The app goes back to the class list with a message (`Classes.tsx` has a new `flash`). A past school year has no button. Neither action deletes a child. (3) **First check, already done:** `FirstCheck.tsx` treats the server's `409 diagnostic_done` as "carry on to Home" instead of an error, for a child looking at an old first-check screen.
- **Needs the matching SERVER (not live yet on 2026-11-25).** The routes are `DELETE /api/teacher/classes/{class}` and `DELETE /api/teacher/classes/{class}/learners/{learner}`, plus the fields `canDelete`, `deletion` (class page), `canRemove` and `class` (learner page); they are in the working tree (`TeacherApiController`, `routes/api.php`, 7 tests in `TeacherClassDeleteApiTest`) and were NOT merged to the live branch when this APK was built. An app newer than its server is safe: the fields are optional, so the new buttons simply do not appear until the server has them. The first check change needs only the 409, which is live (`907491c`).
- APK: `D:\tools\apk-out\TaraBasa-AI-0.6.4-test24.apk` (44,732,212 bytes, about 45 MB, versionCode 24, SHA-256 `ab6e523af5e53fe207b289be5c0ca864ca93944be96f471c52f515e48fb15dd0`). Tester pack: `D:\tools\apk-out\TaraBasa-0.6.4-tester-pack.zip` (25.8 MB: the APK, its checksum, START-HERE and the two checklists; the Teacher and Parent checklist has new steps 5d and 5e). Nothing has been sent or installed.
- Checked inside the file (`aapt2 dump badging` and the JS bundle, compared with 0.6.3): package `com.tarabasaai.app`, versionName 0.6.4, versionCode 24, arm64-v8a only, the same permissions as 0.6.3, the live address in the bundle, no `127.0.0.1` and no `localhost:8123`, and every new string present (and absent from 0.6.3): "Take out of class", "Remove from class", "Delete class", "Delete this class?", "released, not deleted", "Type the class name", `diagnostic_done`, `confirm_name`. The word "localhost" appears once, as the same library string in the same place as in 0.6.3.
- Before the build: `tsc --noEmit` clean, `MobileVersionTest` and the recording rules test pass, the full server suite passed (936 tests), and the new screens were used in the browser preview against a local server at 390x844 and 360x640 (remove, delete with and without the typed name, cancel, the message after). The stale first check was reproduced with a fresh demo child (finished behind the app's back) and went to Home. A whole first reading check, speech scoring, the games and the Teacher, Parent and child screens also ran against the live speech service with computer voices. NOT checked on a real phone.
- **Build note.** The first attempt (the usual settings: 3 cores, one Gradle worker, `-Xmx1536m`) stopped after 6.5 minutes with "LLVM ERROR: out of memory" in clang (about 0.8 GB of 7.7 GB free). What worked: finish the C++ with ONE compiler job at a time in the folder the failed run left behind (`ninja -C D:\tb\android\app\.cxx\RelWithDebInfo\<hash>\arm64-v8a -j 1 appmodules react_codegen_rnsvg react_codegen_safeareacontext`, about 9 minutes), then run Gradle again as before (it found the C++ built; "BUILD SUCCESSFUL in 33m 57s"). Start the build as a detached process so it survives the end of a chat session.
- The release is still signed with the debug key (fine for testers, not for the Play Store).

## Version 0.6.3 (2026-11-19): the game Sound Hunt, one shared voice, and the letters A and I said apart

- **0.6.3** (0.6.2 plus this; send 0.6.3): (1) **Sound Hunt**, a new Practice Game with no microphone (`src/SoundHunt.tsx`): Tara asks which of three words rhymes with, starts like or ends like another word; the child taps a card (it says its word) and confirms with "That one!". Three levels (rhymes, first sounds, last sounds), 3 questions a round, up to 3 rounds, never "wrong" ("Let's listen again", then Tara says the answer). A child on the Letters step only hears the cards (Word 1 to 3, one colour each); a child who reads sees the words too. It is the first card on the Games list, with "Good for you" for the Letters and Words steps. Everything it asks and says is built by the server (`GET /api/learner/games/sounds`), so the phone and the website ask the same things; the numbers are kept equal to `config/practice_games.php` by `PracticeGameRulesTest`. (2) **One shared voice** (`src/speech.ts`): every read-aloud place (Balloon Pop, Word Train, Sentence Stars, Syllable Steps, the first check, the warm-up, the reading screens) now picks the best English voice the phone has (Philippine English first, natural and enhanced voices, women's names before men's names), instead of the phone's default. Tara's recorded clips are played instead when the server has them (none yet). (3) **The letters A and I:** Word Train's letter names come from one list (`LETTER_NAMES` in `src/gameKit.tsx`, equal to `config/voice.php` on the server, a test fails if they differ). The letter A was "ay", which a Philippine English voice reads like "eye"; it is now "eigh". Chosen by reading, not by listening: please listen on a real phone.
- **Needs the live server from `cb9fed0` or later** (it has the new routes). An older server would answer 404 for the Sound Hunt screen; the Games list handles an old server (no card flag), but Sound Hunt itself needs the new one. The live site was on `cb9fed0` from 2026-11-19.
- **What to look at on a real phone** (nobody has tried any of this on a phone): the Sound Hunt card and a whole game with sound on; whether the voice that speaks is a clear one and not a robotic one (Settings, Text-to-speech output, on the phone, decides which voices exist); Word Train on a Letters step child: A and I must sound different; a 360x640 phone must show all three cards and the button without scrolling (checked in a browser only).
- **Not in this build:** the recorded voice clips (not made yet; the owner runs `tools/make-voice-clips.py` with their own Azure key). The permissions, the live address and the signing are the same as 0.6.2.
- APK: `D:\tools\apk-out\TaraBasa-AI-0.6.3-test23.apk` (44,721,836 bytes, about 45 MB, versionCode 23, SHA-256 `cd106faa8b0fbae5ef3855f61db8cf738b1edc799bb516224c7d225b7a3a7082`). Tester pack:
  `D:\tools\apk-out\TaraBasa-0.6.3-tester-pack.zip` (27.4 MB: the APK, its checksum, START-HERE and the two checklists; the Learner checklist starts with a "New in 0.6.3" part for Sound Hunt, the voice and A versus I).
  Nothing has been sent or installed.
- Checked inside the file (`aapt2 dump badging` and the JS bundle): package `com.tarabasaai.app`, versionName 0.6.3, versionCode 23, arm64-v8a only, the same permissions as 0.6.2, the live address in the bundle, and the
  Sound Hunt strings (`games/sounds`, `sounds=1`, "Which one rhymes with", "Good for you", "eigh", the letter clip keys). The word "localhost" appears once in the bundle, but it is a library string that is
  identical in 0.6.1 and 0.6.2; the app's own code only mentions it in comments and never calls it. The "Let's listen again" line is not in the bundle on purpose: the server sends it. Before the build: `tsc --noEmit` clean,
  `MobileVersionTest` passes, the full suite passed (853 tests) on the committed code, and Sound Hunt was played in the browser preview at 390x844 and 360x640 (hear-only and hear-and-read). NOT checked on a real phone.
- **Build note.** Built from `D:\tb` with 3 CPU cores, one Gradle worker and `-Xmx1536m` (only about 0.5 to 0.8 GB of memory was free), in about 31 minutes. The build script reported "failed" at the end, but only because
  PowerShell turned an Expo warning ("The NODE_ENV environment variable is required but was not specified") into an error after Gradle had started; Gradle finished by itself and the APK is complete. In a script, do not
  set `$ErrorActionPreference = 'Stop'` around `gradlew.bat`, or check the APK file rather than the script's exit code.
- The release is still signed with the debug key (fine for testers, not for the Play Store).

## Version 0.6.2 (2026-11-18): easy PIN refused when adding a child, class list names

- **0.6.2** (0.6.1 plus this; send 0.6.2): (1) **Add a child, last step:** a PIN of four of the same number (1111) or a straight run (1234, 4321) is refused with a sentence
  under the PIN box, and the helper line says so (`easyPin()` in `src/parent/AddChild.tsx`). It is the same rule the server now has when a child is added (`PinRules`, in
  `ParentChildService`, live since commit `c0a5d7a`) and when a guardian makes a new PIN. (2) **Class list:** a learner's tag (Needs support, Ready to move up...) now sits
  UNDER the name (`ListRow` has a new `below` prop in `src/teacher/kit.tsx`), so a long tag no longer squeezes the name into a few letters per line.
- APK: `D:\tools\apk-out\TaraBasa-AI-0.6.2-test22.apk` (42.6 MB, versionCode 22, SHA-256 `55c148393215bdae5b3248f328848ec1930aa5375eacecbd63c184803f2523fc`). Tester pack:
  `D:\tools\apk-out\TaraBasa-0.6.2-tester-pack.zip` (the APK, its checksum, START-HERE and the two checklists with the two new things to look at).
- Checked inside the file (`aapt2 dump badging` and the JS bundle): package `com.tarabasaai.app`, versionName 0.6.2, versionCode 22, arm64-v8a only, the same permissions as 0.6.1
  (camera, microphone, internet, vibrate, wake lock, network state, audio settings, foreground service for sound), the live address in the bundle, no localhost, both new PIN
  sentences present. Before the build: `tsc --noEmit` clean, `MobileVersionTest` passes (app.json and `APP_VERSION` agree), the class list checked in the browser at 360, 390
  and 430 px, and the PIN sentence seen in the real wizard. NOT checked on a real phone.
- **Build note.** The first attempt (from a copy in `D:\tb`, as above) stopped in Gradle: the C++ compiler crashed ("Exception Code: 0xC000001D", "IO failure on output
  stream") while this computer had only about 0.8 GB of its 7.7 GB of memory free. Running Gradle again in the same folder with 3 CPU cores (`ProcessorAffinity` 7), one worker
  (`--max-workers=1`) and `-Xmx1536m` built it cleanly (the retry took about 50 minutes). If it happens again, close Chrome and other programs first.
- The release is still signed with the debug key (fine for testers, not for the Play Store).

## Version 0.6.1 (2026-10-24): a profile photo for Teachers and Parents

- **0.6.1** (0.6.0 plus this; send 0.6.1, not 0.6.0): My profile (Teacher and Parent) has a new **Profile photo** card at the top: Choose a photo, Change photo and
  Remove photo. The picture is chosen from the phone's photos (the gallery only, never the camera, because the Privacy Policy says so), cut to a centred square by
  the phone's own cropper, shrunk to 480 by 480 and saved as a small JPEG (`src/profilePhoto.ts`, new package `expo-image-manipulator`), then sent as plain bytes like a
  recording (`api.uploadProfilePhoto`, `POST /api/auth/profile/photo`; `DELETE` removes it). The server keeps it in the database, so it survives a restart.
- **Private.** Only the person it belongs to can open it (`GET /photos/user/{id}`, 404 for everyone else, including an Admin and a child), so the phone downloads it with
  its sign in token (`api.fetchPhotoDataUri`), keeps it in memory (`photoCache.ts`) and forgets it at sign out (`clearToken`). The circle shows it over the initial
  (`AccountAvatar.tsx`): Teacher Home, Teacher More, Parent Home, Parent Progress and My profile. If the photo cannot be had, the initial stays.
- The Parent's top corner on Home and Progress now shows the person's initial circle (or photo) instead of the generic user icon.
- The server tells the app the address in `account.photoUrl` (the login answer, `GET /api/auth/me` and every profile change). An older server simply has no
  `photoUrl`, so an app newer than its server shows initials and no photo card works until the server is updated (the server part must be live first).
- Checked: `tsc --noEmit` clean; server tests (`ProfilePhotoTest` 10, `MobileVersionTest` 5) pass; the website flow was driven in a real browser. NOT checked on a real
  phone: the system photo picker and cropper, the shrinking, the upload, and the photo showing in the circles.

## Version 0.6.0 (2026-10-23): "Add a learner" like the website, and a photo of the card

- **0.6.0** (0.5.9 plus this; send 0.6.0): the Teacher's class screen now has ONE button, **Add a learner**, which opens a sheet in the same order as the
  website's window: **Scan QR codes** (the camera, one card after another), **Use a photo of the code** (pick photos of cards from the phone's gallery,
  for example a picture a parent sent; several at once), then **OR TYPE THE CODE** with the one-grade note, the class's reading level note and the live
  code check (`src/teacher/AddLearner.tsx`; the typed panel moved there from `ClassScreen.tsx`). Every route goes through the same server rules (one grade
  per class, the reading level guard, the parent is told).
- A child's **Scan my card** screen has the same photo option ("Use a photo of my card", in the camera view and on the permission screen).
- **How a photo is read:** `src/cardPhoto.ts` opens the gallery with `expo-image-picker` (new package, `~57.0.20`; the config plugin is in `app.json`
  and must NOT be given `microphonePermission: false`, which would block every recording) and reads the QR with `expo-camera`'s `scanFromURLAsync`
  (Google ML Kit on the phone, so it needs Google Play services). Only a real TaraBasa card counts (shape and check digit), each photo has a 15 second
  limit, and the picture never leaves the phone. Guarded by `tests/Feature/MobileVersionTest.php`.
- **Checked in the browser preview, not on a phone:** the sheet looks and behaves like the website's; the live typed check shows "Keep typing" and the
  server's reason; a picture with no QR gives "No TaraBasa learner card was found in that photo"; a picture of a real card QR added a throwaway child
  ("PhotoTest Qr added to Sampaguita", since removed). The phone's own gallery picker and ML Kit decoding have not been tried.
- Preview tip: start it with plain `npx expo start --web --port 8081`. With `CI=1` it does not watch files and keeps serving the old screens.

## Next steps, in order
0. **RESOLVED 2026-10-12 (blocker found and fixed the same evening): the live server now has the newer phone endpoints.** Render was
   on `66ebc30`, which lacked practice tries, My Shelf, Games, the warm-up call and the new Home numbers. With the owner's yes,
   `mobile-app` was merged into `claude/admin-dashboard-approvals-62dcd0` (merge commit `8e1caa4`, fast-forward push, no migrations,
   packages or Docker changes). Render deployed it by 20:43: the website pages answer 200, the new phone routes answer 401 (they exist
   and want a login), and `/privacy` has "The phone app". Not yet tried with a real login from a phone.
   A second merge on 2026-10-13 (`ed5c5c6`) added the `pathProgress` field for the reading path; website pages and `/privacy` answered 200
   and the dashboard route 401 afterwards (the first request took 36 s, the service was waking or deploying).
   The tester has NOT been sent anything yet (the owner waited until the whole Learner end was finished), so send 0.4.2 (the latest), not 0.4.1, 0.4.0, 0.3.2 or older.
1. A tester runs `PHONE-TEST-CHECKLIST.md` on a real Android phone (0.3.1) and reports back. How to prepare it: `TEST-SETUP.md`.
   What to expect and what is risky: `APP-REVIEW.md`.
2. Fix what that finds (most likely the microphone file format, upload time, the camera, or a screen that does not fit), and bump the
   version (0.3.2 and so on; always a new `versionCode`).
3. Play Store: the account and the closed test take at least 14 days (see `PLAY-STORE-PLAN.md`), so decide the account owner now.

## Known gaps in the API for the phone
Avatar photos (they vanish on a redeploy, so the app shows the child's initial), `GET /api/learner/activities` has no pagination
(fine for a class sized list).
