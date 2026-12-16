import { Platform } from 'react-native';
import { File } from 'expo-file-system';
import { buildMultipart, newBoundary, type MultipartPart } from './multipart';
import { API_URL, APP_VERSION, REQUEST_TIMEOUT_MS, UPLOAD_QUICK_FAILURE_SECONDS, UPLOAD_RETRY_PAUSES_MS, UPLOAD_TIMEOUT_MS } from './config';
import { forgetPhotos } from './photoCache';
import { discardRecording } from './recordingFiles';
import { ensureAwake, forgetAwake, wake } from './serviceWake';
import * as storage from './storage';

const TOKEN_KEY = 'tarabasa_token';
const ACTOR_KEY = 'tarabasa_actor';

// Set once by the app: called when the server says the saved sign in is no longer good (a 401), so the app can go back to sign in.
let onUnauthorized: (() => void) | null = null;
export function setUnauthorizedHandler(handler: (() => void) | null) {
  onUnauthorized = handler;
}

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public body: unknown = null,
    // 'network' = the request never got an answer (no connection); 'timeout' = it waited too long and the phone gave up;
    // 'server' = the server answered (any status); 'file' = the recording could not be found on the phone.
    public kind: 'network' | 'timeout' | 'server' | 'file' = 'server',
    public seconds = 0,
    // What the phone itself said went wrong (for example "Network request failed"). Only used for the technical note.
    public detail = '',
  ) {
    super(message);
  }
}

const sleep = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));

export type LearnerPayload = {
  id: number;
  learnerCode: string;
  firstName: string;
  gradeLevel: string | null;
  avatarId: string | null;
  avatarPhotoUrl: string | null;
  masteryLevel: string;
  points: number;
  /** The old stored counter (one per scored reading). The number shown as days in a row is dayStreak. */
  streak: number;
  dayStreak: number;
  readingFontStep: number;
  themeColor: 'blue' | 'pink' | string;
  /** The four step path: 1 Letter Explorer to 4 Story Reader. step is null before the first check. */
  readingStep: { step: number | null; name: string };
};

export type LoginResult = {
  token: string;
  needsDiagnostic: boolean;
  learner: LearnerPayload;
};

export type Home = {
  learner: LearnerPayload;
  readingPath: { step: number; name: string; skill: string; blurb: string; isCurrent: boolean }[];
  /** Great readings counted toward growing on the child's own step (for the ring on the reading path). */
  pathProgress?: { have: number; need: number; atTop: boolean };
  competencyProgress: unknown[];
  streak: { days: number; week: { label: string; done: boolean }[] };
  weeklyGoal: { done: number; target: number; met: boolean };
  growth: { days: { label: string; count: number; isToday: boolean; isFuture: boolean }[]; scale: number };
  badges: Badge[];
};

export type Badge = {
  code: string;
  name: string;
  description: string;
  /** The group it belongs to, such as Reading or Streaks. */
  category: string;
  /** A Phosphor icon name, the same icon the website shows. */
  icon: string;
  earned: boolean;
  earnedAt: string | null;
  comingSoon: boolean;
  /** How far the child is toward it, when that can be counted. */
  current: number | null;
  target: number | null;
};

export type NewBadge = { code: string; name: string; description: string; icon: string };

/** One word of the passage, after scoring. */
export type WordResult = {
  text: string;
  status: 'correct' | 'repeated' | 'skip' | 'sub' | 'mispronounced' | 'unsure';
  heard: string | null;
};

export type PracticeOutcome =
  | { status: 'no_tries_left'; triesLeft: 0 }
  | { status: 'unclear'; triesLeft: number }
  | {
      status: 'scored';
      accuracy: number;
      wordBreakdown: WordResult[];
      extraWordsSaid: string[];
      wordsToPractice: number | null;
      wordCounts: { right: number; total: number; notSure: number } | null;
      triesLeft: number;
    };

export type ReadingOutcome =
  | { status: 'unclear'; final: boolean }
  | {
      status: 'scored';
      learner: LearnerPayload;
      accuracy: number;
      wcpm: number | null;
      levelBefore: string;
      levelAfter: string;
      levelChanged: boolean;
      levelWentUp: boolean;
      progress: {
        moved: 'up' | 'down' | null;
        stepChanged: boolean;
        stepAfter: string | null;
        have: number;
        need: number;
        nextStep: string | null;
      } | null;
      pointsEarned: number;
      wordBreakdown: WordResult[];
      extraWordsSaid: string[];
      wordsToPractice: number | null;
      wordCounts: { right: number; total: number; notSure: number } | null;
      /** Position in `wordBreakdown` to picture address, for an activity of single words. */
      wordPictures?: WordPictureList;
      comprehension: {
        correctCount: number;
        totalCount: number;
        breakdown: { question: string; picked: string | null; correctAnswer: string; isCorrect: boolean }[];
      } | null;
      newBadges: NewBadge[];
    };

/** A story on the shelf: one the child really read. Times read and the last day, never a percentage. */
/** `picture` is the story's one picture, worn as a sticker on the shelf. */
export type Book = { id: number; title: string; wordCount: number | null; timesRead: number; lastRead: string | null; picture?: string | null; photo?: string | null };

/** A story of "Books for you": read for fun, nothing saved. */
export type LibraryBook = { slug: string; grade: string; title: string; lines: string[]; cover?: string | null };

export type BookDetail = { id: number; title: string; instructions: string | null; passageText: string; wordCount: number | null; picture?: string | null; photo?: string | null };

/** The server sends a list when every word has a picture and an object when only some do. Both read the same way. */
export type WordPictureList = Record<number, string> | string[];

/** A free re-read: feedback only. Nothing is saved, so there are no points and no level here. */
export type RereadOutcome =
  | { status: 'unclear' }
  | {
      status: 'scored';
      accuracy: number;
      wordBreakdown: WordResult[];
      extraWordsSaid: string[];
      wordsToPractice: number | null;
      wordCounts: { right: number; total: number; notSure: number } | null;
      wordPictures?: WordPictureList;
    };

/** What the Games screen needs from the server. */
export type GamesInfo = {
  /** A game the child's own reading says would help most, or null. Never a gate: every game is always playable. */
  recommended: GameName | null;
  /** Why: 'letters', 'own-words', 'first-words', 'sentences' or 'long-words'. */
  reason: 'letters' | 'own-words' | 'first-words' | 'sentences' | 'long-words' | null;
  /** The level a game starts at, 1 to 3, from the child's step on the reading path. */
  startLevel: number;
  /** False for a child still on the Letters step (no word level yet): the Syllable Steps card is not shown to them. Missing on an older server. */
  syllableSteps?: boolean;
  /** True when the child is on the Letters step or the first words step: Sound Hunt is marked "Good for you". Missing on an older server. */
  goodForYou?: boolean;
  /** How many words the child has to practise and has learned. Missing on an older server, and then the "My words" card is not shown. */
  myWords?: { toPractise: number; learned: number };
};

/** One of the child's own missed words. The picture is not sent here: it only shows after a try. */
export type MyWord = { id: number; word: string; note: string; dots: number; hasPicture: boolean };
export type LearnedWord = { word: string; picture: string | null };
export type MyWordsList = { toPractise: MyWord[]; learned: LearnedWord[]; dotsToLearn: number; perSitting: number };
/** What one try came to. `judged` is false when nothing could be made out (silence), so the child is never told they were wrong. */
export type WordTry = { status: 'heard' | 'again' | 'unavailable'; matched: boolean; judged: boolean; heard: string | null; dots: number; learned: boolean; picture: string | null };

/** A child's missed word as their teacher or parent reads it. */
export type AdultWord = { id: number; word: string; kind: 'skipped' | 'pieces' | 'heard' | 'missed'; heard: string | null; dots: number };
export type RemovedWord = { id: number; word: string };
export type TeacherWords = { items: AdultWord[]; removed: RemovedWord[]; canChange: boolean; dotsToLearn: number };
export type ChildWords = { canRemove: boolean; items: AdultWord[]; removed: RemovedWord[] };

/** The words a game can use at each level (the child's own missed words first, then ones that practise their kind of mistake, then the level's list). */
export type WordPool = { struggling: string[]; fallback: string[]; favoured: string[]; classWords?: string[]; topicWords?: string[] };
export type WordLevels = {
  startLevel: number;
  levels: Record<string, WordPool>;
};

/** Word Train: rows of words, or rows of letters for a child still on the letters step. */
export type TrainLevels = {
  startLevel: number;
  mode: 'letters' | 'words';
  /** How many cars at each level. */
  cars: Record<string, number>;
  levels: Record<string, WordPool>;
  /** Tara's recorded letter clips, key (l-a to l-z) => address, only when ALL 26 exist. Empty (or missing on an older server) otherwise. */
  clips?: Record<string, string>;
};

/** Sentence Stars: the level's sentences, and the ones that suit this child listed first as "preferred". */
export type SentenceLevels = {
  startLevel: number;
  levels: Record<string, { preferred: string[]; fallback: string[]; classSentences?: string[] }>;
};

/** Syllable Steps: a longer word with its parts and the sentence read at the end. */
export type SyllableWord = { word: string; parts: string[]; sentence: string };
/** `own` are words the child has missed, `level` the level's own words, `review` easier levels' words for when the level's run out. */
export type SyllableLevels = {
  startLevel: number;
  /** How many times each part is said in the drill. */
  repeat: number;
  levels: Record<string, { own: SyllableWord[]; level: SyllableWord[]; review: SyllableWord[] }>;
};

/**
 * Sound Hunt: listen and tap, no microphone. Every question and every line Tara says is built by the server (App\Support\SoundHunt), so the
 * phone asks exactly what the website asks. A line is the clips that make it (keys into `clips`) and the plain words to read with the
 * phone's own voice when a clip is missing.
 */
export type SoundLine = { parts: string[]; text: string };
export type SoundQuestion = {
  kind: 'rhyme' | 'first' | 'last';
  target: string;
  answer: string;
  /** Three words, one of them the answer, already in a random order. */
  choices: string[];
  /** How many letters at the end of a rhyming word are the part that rhymes (a first or last sound is one letter). */
  mark: number;
  say: { ask: SoundLine; again: SoundLine; right: SoundLine; reveal: SoundLine };
  /** What the screen writes after an answer. */
  screen: { right: string; again: string; reveal: string };
};
export type SoundHuntData = {
  startLevel: number;
  /** False for a child on the Letters step: the cards only play their word, they do not show it until the answer. */
  readsWords: boolean;
  levels: Record<string, SoundQuestion[]>;
  levelNames: Record<string, string>;
  /** word => the address of its picture. Missing on a server older than this app, and then the cards behave as before. */
  pictures?: Record<string, string>;
  /** Tara's recorded clips that exist, key => address. Empty until the clips have been made: the phone's own voice reads every line then. */
  clips: Record<string, string>;
};

/** Syllable Steps and Sound Hunt are the two games whose cards a build must know about; the others are older. */
export type GameName = 'balloon-pop' | 'word-train' | 'sentence-stars' | 'syllable-steps' | 'sound-hunt';

/** What a finished game tells the server, so the Games badges can be earned. */
export type GameFinishBody = { level_reached: number; top_level_cleared: boolean; had_perfect_round: boolean; rounds: number };

export type CheckOutcome =
  | { status: 'unclear'; final: boolean }
  | { status: 'continue'; message: string; passagesDone: number; maxPassages: number }
  | { status: 'finished'; finalLevel: string; resultLabel: string | null; newBadges: NewBadge[] };

export type ActivityOption = {
  id: number;
  title: string;
  competency: string | null;
  difficultyTier: string | null;
  source: string;
  isRecommended: boolean;
  practice: string | null;
  wordCount: number | null;
  /** Too long for where this child is now. Shown last and marked "for later", never hidden. */
  later: boolean;
};

export type ActivityDetail = {
  id: number;
  title: string;
  instructions: string | null;
  passageText: string;
  wordCount: number | null;
  /** Questions and their choices only. The right answer never leaves the server. */
  quizQuestions: { question: string; choices: string[] }[];
  /** The story's one picture, or null. Shown while listening and practising, never on the counted reading. */
  picture?: string | null;
  /** The teacher's own picture, which takes its place: a path on this server, opened with the sign in token. */
  photo?: string | null;
  practice: { triesLeft: number; startAt: 'listen' | 'try' | 'real' };
};

/** One question about a story in the first check. The right answer never leaves the server. */
export type CheckQuestion = { question: string; choices: string[] };

/** What the child picked for each question, and which ones they looked at the story again for. */
export type CheckAnswers = { answers: string[]; lookedBack: boolean[] };

export type DiagnosticPassage = {
  activity: {
    id: number;
    title: string;
    passageText: string;
    kind: 'letters' | 'passage';
    prompt: string;
    letters: { upper: string; lower: string }[] | null;
    // The next three come from a server of December 2026 or later: 'story' items carry five questions.
    part?: 'letters' | 'words' | 'story';
    label?: string;
    questions?: CheckQuestion[];
  };
  passageNumber: number;
  maxPassages: number;
};

export async function getToken() {
  return storage.getItem(TOKEN_KEY);
}

export async function saveToken(token: string) {
  await storage.setItem(TOKEN_KEY, token);
}

export async function clearToken() {
  await storage.removeItem(TOKEN_KEY);
  await storage.removeItem(ACTOR_KEY);
  // a profile photo downloaded for the person who just signed out must not be there for the next person
  forgetPhotos();
}

/** Who the saved token belongs to, so the app opens the right screens when it starts again. */
export type Actor = 'learner' | 'teacher' | 'parent';

export async function getActor(): Promise<Actor> {
  const saved = await storage.getItem(ACTOR_KEY);
  // A phone that signed in before Teachers and Parents existed only ever held a child's token.
  return saved === 'teacher' || saved === 'parent' ? saved : 'learner';
}

export async function saveActor(actor: Actor) {
  await storage.setItem(ACTOR_KEY, actor);
}

async function request<T>(path: string, init: RequestInit = {}, options: { withToken?: boolean; timeoutMs?: number } = {}): Promise<T> {
  const { withToken = true, timeoutMs = REQUEST_TIMEOUT_MS } = options;
  const headers: Record<string, string> = { Accept: 'application/json', ...(init.headers as Record<string, string>) };
  if (withToken) {
    const token = await getToken();
    if (token) headers.Authorization = `Bearer ${token}`;
  }

  const controller = new AbortController();
  let timedOut = false;
  const startedAt = Date.now();
  const timer = setTimeout(() => {
    timedOut = true;
    controller.abort();
  }, timeoutMs);
  let response: Response;
  try {
    response = await fetch(`${API_URL}${path}`, { ...init, headers, signal: controller.signal });
  } catch (err) {
    const seconds = Math.round((Date.now() - startedAt) / 1000);
    const detail = (err instanceof Error ? `${err.name}: ${err.message}` : String(err)).slice(0, 140);
    throw timedOut
      ? new ApiError('TaraBasa did not answer in time. Wait a moment and try again.', 0, null, 'timeout', seconds, detail)
      : new ApiError('We could not reach TaraBasa. Check the internet and try again.', 0, null, 'network', seconds, detail);
  } finally {
    clearTimeout(timer);
  }

  const text = await response.text();
  let body: any = null;
  try {
    body = text ? JSON.parse(text) : null;
  } catch {
    body = null;
  }

  if (!response.ok) {
    if (response.status === 401 && withToken) onUnauthorized?.();
    // Laravel validation errors come back as { message, errors: { field: [..] } }.
    const first = body?.errors ? (Object.values(body.errors)[0] as string[] | undefined)?.[0] : undefined;
    throw new ApiError(first ?? body?.message ?? `Something went wrong (${response.status}).`, response.status, body);
  }
  return body as T;
}

/** Sends one recording (and any quiz answers) to a scoring endpoint as a multipart upload. */
async function uploadAudio<T>(path: string, uri: string, answers?: string[], fields?: Record<string, string>): Promise<T> {
  const buildForm = async () => {
    const form = new FormData();
    if (Platform.OS === 'web') {
      // A browser needs a real file object; a phone takes the file's address.
      form.append('audio', await (await fetch(uri)).blob(), 'recording.m4a');
    } else {
      form.append('audio', { uri, name: 'recording.m4a', type: 'audio/mp4' } as unknown as Blob);
    }
    (answers ?? []).forEach((choice, i) => form.append(`answers[${i}]`, choice));
    Object.entries(fields ?? {}).forEach(([name, value]) => form.append(name, value));
    return form;
  };

  // On a phone: look at the file first, and read it into memory so it can be sent as plain bytes (method A). The
  // file's address method (B) stays as the backup. What each one said goes into the technical note.
  let file = { found: true as boolean | null, bytes: null as Uint8Array | null, size: null as number | null };
  if (Platform.OS !== 'web') file = await readRecording(uri);
  if (file.found === false) {
    throw new ApiError(
      `That recording is no longer on this phone. Please read it again.\nTechnical note: the recording file was not found, app version ${APP_VERSION}.`,
      0, null, 'file', 0,
    );
  }

  // The reading checker may be asleep, and our server cannot wake it: the phone does, and waits for its answer, before
  // the recording is sent. The child already sees the "checking" screen. If it never answers, the recording is sent anyway.
  await ensureAwake('reader');

  let tries = 0;
  for (;;) {
    tries += 1;
    const notes: string[] = [];
    try {
      let result: T | undefined;
      let done = false;

      if (file.bytes) {
        try {
          const boundary = newBoundary();
          const parts: MultipartPart[] = [{ name: 'audio', filename: 'recording.m4a', type: 'audio/mp4', bytes: file.bytes }];
          (answers ?? []).forEach((choice, i) => parts.push({ name: `answers[${i}]`, value: choice }));
          Object.entries(fields ?? {}).forEach(([name, value]) => parts.push({ name, value }));
          result = await request<T>(
            path,
            { method: 'POST', headers: { 'Content-Type': `multipart/form-data; boundary=${boundary}` }, body: buildMultipart(parts, boundary) as unknown as BodyInit },
            { timeoutMs: UPLOAD_TIMEOUT_MS },
          );
          done = true;
        } catch (a) {
          if (!(a instanceof ApiError) || a.status !== 0) throw a;
          // Method A never got an answer. A timeout means the server may be busy scoring it, so do not send a second copy.
          if (a.kind !== 'network') throw a;
          notes.push(`A: ${a.detail || 'failed'} after ${a.seconds} s`);
        }
      }

      if (!done) {
        try {
          // No Content-Type header on purpose: the phone adds the multipart boundary itself.
          result = await request<T>(path, { method: 'POST', body: await buildForm() }, { timeoutMs: UPLOAD_TIMEOUT_MS });
          done = true;
        } catch (b) {
          if (b instanceof ApiError && b.status === 0) notes.push(`B: ${b.detail || 'failed'} after ${b.seconds} s`);
          throw b;
        }
      }
      // The server answered, so the copy of the child's voice on the phone is not needed any more. If the send FAILED the
      // file is kept on purpose, so "Send Again" works; the cache sweep removes it later.
      discardRecording(uri);
      return result as T;
    } catch (e) {
      // The checker refused or failed: "Send Again" asks it afresh instead of trusting an answer from a moment ago.
      if (e instanceof ApiError && (e.status === 429 || e.status >= 500)) forgetAwake('reader');
      if (!(e instanceof ApiError) || e.status !== 0) throw e;
      // A connection that failed within a few seconds never reached the server (a Wi-Fi blip, a mobile data hiccup, the
      // server restarting), so trying again by itself is safe. A request that had waited longer might have been
      // scored already, so that one is left to the child's own "Send Again".
      const neverReachedServer = e.kind === 'network' && e.seconds <= UPLOAD_QUICK_FAILURE_SECONDS;
      if (neverReachedServer && tries <= UPLOAD_RETRY_PAUSES_MS.length) {
        await sleep(UPLOAD_RETRY_PAUSES_MS[tries - 1]);
        continue;
      }
      const what = e.kind === 'timeout' ? `no answer after ${e.seconds} s` : `no connection (${e.seconds} s)`;
      const fileNote = Platform.OS === 'web' ? '' : `, recording ${file.size ?? '?'} bytes${file.bytes ? ' read' : ' not read'}`;
      const how = notes.length ? `, ${notes.join('; ')}` : e.detail ? `, ${e.detail}` : '';
      throw new ApiError(
        `${e.message}\nTechnical note: ${what}, tried ${tries} time${tries === 1 ? '' : 's'}${fileNote}${how}, app version ${APP_VERSION}.`,
        0, null, e.kind, e.seconds, e.detail,
      );
    }
  }
}

/** Reads one recording from the phone's cache. found: true or false, or null when the phone would not say. */
async function readRecording(uri: string): Promise<{ found: boolean | null; bytes: Uint8Array | null; size: number | null }> {
  try {
    const f = new File(uri);
    if (!f.exists) return { found: false, bytes: null, size: null };
    let bytes: Uint8Array | null = null;
    try {
      bytes = await f.bytes();
    } catch {
      bytes = null; // the file's address method still gets its chance
    }
    return { found: true, bytes, size: typeof f.size === 'number' ? f.size : bytes ? bytes.length : null };
  } catch {
    return { found: null, bytes: null, size: null };
  }
}

export const myWords = () => request<MyWordsList>('/api/learner/words');
/** One recording of one of the child's own words. */
export const tryMyWord = (id: number, uri: string) => uploadAudio<WordTry>(`/api/learner/words/${id}/try`, uri);

export function login(learnerCode: string, pin: string) {
  return request<LoginResult>(
    '/api/learner/login',
    { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ learner_code: learnerCode, pin }) },
    { withToken: false },
  );
}

export function logout() {
  return request<{ ok: boolean }>('/api/learner/logout', { method: 'POST' });
}

// ------------------------------------------------------------------ Teacher and Parent accounts (email and password)

/** What the app may know about a Teacher or Parent. The server never sends a password, a token list or anything internal. */
export type Account = {
  id: number;
  role: 'teacher' | 'parent';
  firstName: string;
  middleInitial: string | null;
  lastName: string;
  /** The last name without its suffix, and the suffix ("Jr."). A server from before December 2026 sends neither. */
  surname?: string;
  suffix?: string | null;
  email: string;
  contactNumber: string | null;
  /** The address of the person's own profile photo, or null when there is none. Private: it needs this person's sign in to open. */
  photoUrl?: string | null;
  /** Only for a Teacher. status is Pending until the Admin approves the school details. */
  teacher?: {
    status: 'Pending' | 'Active' | 'Rejected' | string | null;
    schoolName: string | null;
    /** The grades they may open classes for (the Admin has confirmed them). */
    grades: string[];
    /** Asked for more grades and waiting for the Admin: the grades asked for, the part that is new, and the note about who at the school can confirm. */
    gradesPending?: { grades: string[]; added: string[]; note: string | null; requestedAt: string | null } | null;
    /** The Admin's latest answer about grades (kept 30 days), so it can be shown after the fact. */
    gradesDecision?: { approved: boolean; message: string; at: string | null } | null;
    freeCredits: number;
  };
};

export type AccountLogin = { token: string; account: Account };

/** The server's answer to a sign up. With "confirm your email first" on (the default) there is no token yet. */
export type Registered =
  | { status: 'confirm_email'; email: string; maskedEmail: string; firstName: string; role: 'teacher' | 'parent' }
  | { status: 'signed_in'; token: string; account: Account };

export type TeacherSignUp = {
  first_name: string;
  middle_initial: string;
  last_name: string;
  suffix?: string;
  email: string;
  password: string;
  password_confirmation: string;
  school_name: string;
  contact_number?: string;
  grades_mode: 'single' | 'multi';
  grades_handled: string[];
  /** The adult's "I agree" box (Terms of Use and Privacy Policy). The server keeps a record of it. */
  accepts_terms: boolean;
};

export type ParentSignUp = Omit<TeacherSignUp, 'school_name' | 'contact_number' | 'grades_mode' | 'grades_handled'>;

const json = (body: unknown): RequestInit => ({ method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });

/** Email and password. Refusals carry the website's own wording, and `body.error` says why (see accountRefusal). */
export function accountLogin(email: string, password: string) {
  return request<AccountLogin>('/api/auth/login', json({ email: email.trim().toLowerCase(), password }), { withToken: false });
}

export function registerTeacher(body: TeacherSignUp) {
  return request<Registered>('/api/auth/register/teacher', json(body), { withToken: false });
}

export function registerParent(body: ParentSignUp) {
  return request<Registered>('/api/auth/register/parent', json(body), { withToken: false });
}

/** "Send the link again". The answer is the same whether or not the address has an account. */
export function resendVerification(email: string) {
  return request<{ message: string }>('/api/auth/resend-verification', json({ email: email.trim().toLowerCase() }), { withToken: false });
}

export function forgotPassword(email: string) {
  return request<{ message: string }>('/api/auth/forgot-password', json({ email: email.trim().toLowerCase() }), { withToken: false });
}

/** Who this saved sign in belongs to. A 401 means it is no longer good. */
export function accountMe() {
  return request<{ account: Account }>('/api/auth/me');
}

export function accountLogout() {
  return request<{ ok: boolean }>('/api/auth/logout', { method: 'POST' });
}

// ------------------------------------------------------------------ Teacher screens

export type TeacherHome = {
  schoolYear: string;
  counts: { classes: number; learners: number; activities: number; approved: number; drafts: number; alerts: number; news?: number; claim: number; credits: number };
  needsSupport: { name: string; title: string; why: string }[];
  needsSupportCount: number;
};

/** The short tag a learner carries when they need the teacher: "Needs support", "Starting to read", "Moved up", "Ready to move up", "Quiet 9 days". */
export type RosterTag = { key: 'support' | 'start' | 'moved' | 'up' | 'quiet'; label: string; tone: 'red' | 'blue' | 'green' | 'amber' };

export type RosterLearner = {
  id: number;
  firstName: string;
  lastName: string;
  name: string;
  code: string;
  grade: string | null;
  /** The Phil-IRI level in a teacher's words: Non-reader, Emerging (the manual's Frustration), Instructional, Independent, or "Not checked yet". */
  level: string;
  /** The level's key: non, frustration, instructional, independent or unchecked. Group by this, not by the word. Missing on an older server. */
  levelBand?: string;
  /** Where the child reads on the ladder (Letters, Words, Short sentences...), once the first check is done. */
  step: string | null;
  tag: RosterTag | null;
  /** A quiet note when the child reads far above or below most of the class. */
  levelCheck: { direction: 'above' | 'below'; text: string } | null;
};

export type ClassCard = {
  id: number;
  name: string;
  grade: string;
  section: string;
  groupTag: string | null;
  schoolYear: string;
  readOnly: boolean;
  learnerCount: number;
  activityCount: number;
  groups: { key: 'support' | 'instructional' | 'independent'; title: string; sub: string; count: number }[];
};

/**
 * Where one school year stands today, from the two dates the teacher typed. The server works out the state and what it allows, and
 * the phone only shows it (an older server sends none of this, so every field that uses it falls back to the old behaviour).
 */
export type SchoolYearInfo = {
  label: string;
  state: 'upcoming' | 'running' | 'moveup' | 'ended' | 'locked';
  /** The words for the state: Upcoming, Current, Move-up open, Ended, Read-only. */
  name: string;
  /** True while the teacher has not typed the dates (taken as 1 June to 31 May). */
  estimated: boolean;
  starts_on: string;
  ends_on: string;
  days_left: number | null;
  key_dates: Record<string, string>;
  can: { manage: boolean; assign: boolean; release: boolean; receive: boolean; edit_dates: boolean; archive: boolean; read: boolean };
};

export type ClassList = {
  schoolYear: string;
  currentSchoolYear: string;
  /** Every school year this teacher has, newest first. */
  years?: string[];
  /** The state and what is allowed for each of those years, and for the one on screen. */
  yearInfo?: Record<string, SchoolYearInfo>;
  year?: SchoolYearInfo;
  readOnly: boolean;
  grades: string[];
  classes: ClassCard[];
  /** Classes this teacher archived, any year (older servers send none). */
  archived?: ArchivedClass[];
};

export type ArchivedClass = { id: number; name: string; grade: string; schoolYear: string; archivedAt: string | null };

export type ClassDetail = {
  class: ClassCard;
  canAdd: boolean;
  /** Where this class's school year stands (older servers send none). */
  year?: SchoolYearInfo;
  /** Archiving the class takes an Active teacher and a school year that is not read only. Optional so an older server just hides the button. */
  canArchive?: boolean;
  /** What archiving would change, counted by the server: the learners who leave the class (they are not deleted). */
  archive?: { learners: number };
  generalLevel: { label: string; source: 'learners' | 'grade' };
  learners: RosterLearner[];
  activities: { id: number; title: string; level: string | null; via: 'class' | 'band' | 'group'; band: string | null; tag: string | null }[];
};

export type ClassBody = { name: string; grade_level: string; section: string; group_tag?: string };

/** The teacher's record of the first reading check. Every line is written on the server, the same words as the website's. */
export type CheckRecord = {
  band: string;
  grade: string;
  date: string | null;
  summary: { badge: string | null; badgeBand: string | null; title: string; text: string };
  practice: { before: string; step: string; after: string };
  partsTitle: string;
  parts: { title: string; score: string; detail: string | null }[];
  storiesTitle: string;
  stories: {
    grade: number;
    own: boolean;
    title: string;
    words: string;
    miscues: string;
    miscuesDetail: string;
    wordReading: string;
    wordFormula: string;
    questions: string | null;
    kinds: string | null;
    comprehension: string | null;
    comprehensionFormula: string | null;
    notAsked: string | null;
    level: string;
    profile: string;
    speed: string;
    speedFormula: string;
    answers: { kind: string; question: string; answered: string; correct: boolean; verdict: string; lookedBack: string }[];
  }[];
  note: string;
};

/** What the parent shared, where the child reads now, and what suits them: the website's learner window, as data. */
/** Another class of the same grade a child can be moved to. */
export type MoveTarget = { id: number; name: string; grade: string; section: string };

export type LearnerPage = {
  learner: RosterLearner;
  /** The class the child is in (optional so an older server is fine). */
  class?: { id: number; name: string; section: string };
  /** Moving needs an Active teacher and a school year in progress. */
  canMove?: boolean;
  /** Taking the child out of this class takes the same. Optional so an older server just hides the button. */
  canRemove?: boolean;
  moveTargets?: MoveTarget[];
  /** How the first reading check worked out the level. Null for a child with no record; absent on an older server. */
  record?: CheckRecord | null;
  /** The words this child missed. Absent on an older server. */
  words?: TeacherWords;
  profile: {
    stage: string | null;
    language: string | null;
    supports: string[];
    interests: string[];
    answers: { question: string; answer: string }[];
    check: { done: boolean; step: string | null; band: string | null; level: string | null };
    startsAt: string | null;
    mismatch: string | null;
    bestFit: { step: string; skill: string; code: string; words: string; level: string; advice: string };
    teach: { element: string; focus: string; moves: string[]; ready: string; watch: string; basis: string };
    pattern: { says: string; tip: string; code: string; codeText: string; early: boolean; examples: string[]; readings: number } | null;
    // The syllable routine for the child's step (null for a child still on the Letters step). Optional so an older server is fine.
    syllables?: {
      level: number;
      name: string;
      pattern: string;
      note: string;
      routine: { step: number; name: string; text: string; scored: boolean }[];
      words: string[];
      suggested: boolean;
      codes: { segment: { code: string; text: string }; blend: { code: string; text: string } };
    } | null;
    progress: { rung: number; step: string; rungLabel: string; nextRungLabel: string | null; have: number; need: number; atTop: boolean } | null;
  };
};

export type JoinResult = { ok: true; learner: RosterLearner } | { ok: false; message: string };

export const teacherHome = () => request<TeacherHome>('/api/teacher/home');

export const teacherClasses = (year?: string) => request<ClassList>(`/api/teacher/classes${year ? `?school_year=${encodeURIComponent(year)}` : ''}`);

export const teacherClass = (id: number) => request<ClassDetail>(`/api/teacher/classes/${id}`);

export const teacherLearner = (classId: number, learnerId: number) => request<LearnerPage>(`/api/teacher/classes/${classId}/learners/${learnerId}`);
/** Take a word off a learner's "My words" list, or put it back. Both answer with the new list. */
export const changeLearnerWord = (classId: number, learnerId: number, wordId: number, change: 'remove' | 'restore') =>
  request<{ words: TeacherWords }>(`/api/teacher/classes/${classId}/learners/${learnerId}/words/${wordId}/${change}`, { method: 'POST' });

/** A new class goes into a school year the teacher already has (`school_year`), or into a new one made by typing its two dates (`starts_on`, `ends_on`). */
export const createClass = (body: ClassBody & { school_year?: string; starts_on?: string; ends_on?: string }) => request<{ class: ClassCard }>('/api/teacher/classes', json(body));

/** Would these two dates be kept as a school year? Asked as they are typed; nothing is saved. `message` is a refusal, `warn` only a caution. */
export type YearCheck = { ok: boolean; message: string | null; warn: string | null; label: string | null };
export const checkSchoolYear = (startsOn: string, endsOn: string, label?: string) =>
  request<YearCheck>(`/api/teacher/school-years/check?starts_on=${encodeURIComponent(startsOn)}&ends_on=${encodeURIComponent(endsOn)}${label ? `&school_year=${encodeURIComponent(label)}` : ''}`);

/** Change the first and last day of one of the teacher's school years; every class of that year follows. */
export const changeSchoolYear = (label: string, startsOn: string, endsOn: string) =>
  request<{ year: SchoolYearInfo }>(`/api/teacher/school-years/${encodeURIComponent(label)}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ starts_on: startsOn, ends_on: endsOn }),
  });

export const moveLearner = (classId: number, learnerId: number, toClassId: number) =>
  request<{ message: string; class: { id: number; name: string } }>(`/api/teacher/classes/${classId}/learners/${learnerId}/move`, json({ to_class_id: toClassId }));

/** Take a learner out of a class. The child is NOT deleted: the account and readings stay, and the parents are told. The answer is the sentence to show. */
export const removeLearnerFromClass = (classId: number, learnerId: number) =>
  request<{ message: string }>(`/api/teacher/classes/${classId}/learners/${learnerId}`, { method: 'DELETE' });

/**
 * Archive a class: hidden and kept, never deleted. Its learners leave the class (they stay with their families). The server checks
 * everything again, whatever the screen allowed.
 */
export const archiveClass = (id: number) => request<{ message: string; released: number }>(`/api/teacher/classes/${id}/archive`, { method: 'POST' });

/** Bring an archived class back. Its learners are added again with their codes. */
export const restoreClass = (id: number) => request<{ message: string }>(`/api/teacher/classes/archived/${id}/restore`, { method: 'POST' });

export const updateClass = (id: number, body: ClassBody) =>
  request<{ class: ClassCard }>(`/api/teacher/classes/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });

/**
 * Put a learner in a class from a code typed (the last 5 characters) or scanned. A refusal is an answer, not an error: it
 * comes back as { ok: false, message } in the website's own words, so the scanner can show it and keep going.
 */
export async function joinLearner(classId: number, code: string): Promise<JoinResult> {
  try {
    return { ok: true, learner: (await request<{ ok: true; learner: RosterLearner }>(`/api/teacher/classes/${classId}/learners`, json({ learner_code: code }))).learner };
  } catch (e) {
    if (e instanceof ApiError && e.status === 422 && typeof (e.body as { message?: unknown } | null)?.message === 'string') {
      return { ok: false, message: e.message };
    }
    throw e;
  }
}

export type CodeCheck = { ok: boolean; message: string; reason?: string };

/**
 * Asked as the last 5 characters are typed: can this code be added to this class? The server answers yes or no with the reason in words
 * (one grade per class, the class's reading level, already in a class...) and never names the child when it is yes. Nothing is changed.
 */
export async function checkLearnerCode(classId: number, code: string): Promise<CodeCheck> {
  try {
    return await request<CodeCheck>(`/api/teacher/classes/${classId}/learners/check`, json({ learner_code: code }));
  } catch (e) {
    if (e instanceof ApiError && e.status === 429) return { ok: false, message: 'Too many checks in a short time. Wait a minute, then type the code again.', reason: 'limit' };
    throw e;
  }
}

// ------------------------------------------------------------------ Teacher: Activities, Alerts, More

export type Level = 'Easy' | 'Medium' | 'Hard';
export type ActivityStatus = 'Draft' | 'Approved' | 'Rejected';

/** The request being written in the background, as the Activities screen follows it. */
export type GenerationStatus = {
  id: number;
  status: 'Queued' | 'Running' | 'Done' | 'Failed' | string;
  active: boolean;
  message: string | null;
  total: number;
  summary: string;
  startedAt: number | null;
};

export type ActivityRow = {
  id: number;
  title: string;
  grade: string;
  type: string;
  level: Level | null;
  aiLevel: Level | null;
  moved: boolean;
  words: number | null;
  status: ActivityStatus;
  shared: boolean;
  assigned: number;
  why: string | null;
  passage: string | null;
};

export type ActivityList = {
  status: ActivityStatus;
  counts: Record<ActivityStatus, number>;
  tiers: Level[];
  locked: boolean;
  credits: number;
  generation: GenerationStatus | null;
  activities: ActivityRow[];
};

/** `reason` is 'grade' when it is blocked because it is another grade (a class only gets activities of its own grade), otherwise it is about length. */
export type Fit = { verdict: 'ok' | 'caution' | 'blocked' | 'unknown'; note: string | null; reason?: string | null };

/** The teacher's own photo or drawing on a story. Missing on a server older than this app, and then the choice is not offered. */
export type OwnPictureInfo = { allowed: boolean; note: string | null; photo: string | null; used: number; max: number };

/** The picture part of one activity (teacher): a story's one picture, or whether single words show pictures after reading. */
export type ActivityPicture =
  | { kind: 'story'; word: string | null; url: string | null; note: string | null; options: { word: string; url: string }[]; canChange: boolean; own?: OwnPictureInfo }
  | { kind: 'words'; on: boolean; hasPictures: boolean; strip: string[]; canChange: boolean };

export type ActivityPage = ActivityRow & {
  /** Missing on an older server, and null for a kind of activity with no picture. */
  picture?: ActivityPicture | null;
  instructions: string;
  competency: string | null;
  topic: string | null;
  features: string[];
  levelMeaning: string | null;
  band: { min: number; max: number } | null;
  lengthFits: boolean | null;
  basis: { className: string; lines: string[] } | null;
  givenTo: string[];
  listing: { price: string; stars: number | null; ratings: number } | null;
  /** Only for an Approved activity: where it can be given, and how well it suits each place. */
  targets?: {
    classes: { id: number; name: string; grade: string; fit: Fit }[];
    groups: { tag: string; fit: Fit }[];
    learners: { id: number; name: string; className: string | null; fit: Fit }[];
  };
};

export type PlaceResult = { message: string; undo: boolean; activity: ActivityRow };

export type GenerateOptions = {
  credits: number;
  locked: boolean;
  grades: string[];
  /** fromGrade: the first grade that may ask for the skill (Grade 1 Foundational only, 2 adds Fluency, 3 adds Comprehension). Missing on an older server. */
  competencies: { key: string; label: string; description: string; types: string[]; fromGrade?: number }[];
  typeLabels: Record<string, string>;
  /** [min, max] words for each activity type, grade number and level (the keys easy, medium, hard). */
  bands: Record<string, Record<string, Record<string, [number, number]>>>;
  /** The kind of words for each grade number and activity type: [Easy, Medium, Hard]. Missing on an older server. */
  shapes?: Record<string, Record<string, [string, string, string]>>;
  levelInfo: Record<Level, { short: string; long: string }>;
  maxPerLevel: number;
  /** For each grade number, activity type and level: [approved, drafts]. */
  have: Record<string, Record<string, Record<string, [number, number]>>>;
  baseSeconds: number;
  extraSeconds: number;
  classes: { id: number; name: string; grade: string }[];
  generation: GenerationStatus | null;
};

export type GenerateBody = {
  grade_level: string;
  competency: string;
  activity_type: string;
  levels: Record<Level, number>;
  topic?: string;
  teacher_notes?: string;
  class_id?: number;
};

export type AlertKind = 'support' | 'start' | 'up' | 'quiet';

export type AlertItem = {
  kind: AlertKind;
  variant: string | null;
  learnerId: number;
  classId: number | null;
  className: string | null;
  name: string;
  title: string;
  evidence: string;
  why: string | null;
  pattern: string | null;
  basis: string | null;
  at: string;
  suggestion: {
    level: Level | null;
    tip: string | null;
    activity: { id: number; title: string; words: number | null; level: Level | null; skill: string | null; code: string | null; why: string | null } | null;
  } | null;
};

/** A message about one of the teacher's own shared activities: it was shared, or a parent gave it stars. */
export type TeacherNews = { id: number; rating: boolean; message: string; read: boolean; day: string; at: string };

/** `news` is missing from a server that is older than this app. */
export type AlertList = { filter: 'all' | AlertKind; counts: Record<'all' | AlertKind, number>; alerts: AlertItem[]; news?: TeacherNews[]; newsUnread?: number };

export type AnalyticsOverview = {
  period: 'week' | 'month' | 'all';
  periods: Record<string, string>;
  classes: { id: number; name: string; grade: string; schoolYear: string }[];
  scope: string;
  learners: number;
  readings: number;
  bySource: { teacher: number; parent: number };
  average: number | null;
  change: number | null;
  needSupport: number;
  levels: { key: string; label: string; count: number }[];
  checked: number;
  missedWords: Record<string, number>;
  patterns: { key: string; label: string; misses: number; learners: number }[];
  assignments: { title: string; for: string; total: number; done: number; average: number | null }[];
  /** "Did the class activities help?": activities written for a class against general ones, for the same children (one entry per class that has any). Optional: an older server does not send it. */
  outcomes?: ClassOutcome[];
};

export type ClassOutcome = {
  classId: number;
  className: string;
  written: number;
  for: { readings: number; learners: number; avg: number | null };
  general: { readings: number; learners: number; avg: number | null };
  paired: number;
  difference: number | null;
  verdict: 'higher' | 'similar' | 'lower' | null;
  state: 'not_read_yet' | 'early' | 'enough';
  headline: string;
  detail: string;
};

export type PromotionsData = {
  /** Where the teacher's school year stands, so the screen can say when release opens (an older server sends none). */
  year?: SchoolYearInfo;
  release: { id: number; name: string; grade: string; learners: { id: number; name: string; nextGrade: string | null }[] }[];
  claim: { id: number; name: string; nextGrade: string; releasedBy: string | null; releasedAt: string | null; classes: { id: number; name: string }[]; note?: string | null }[];
  claimable: number;
};

// ------------------------------------------------------------------ Parent

/**
 * What a parent sees about how a child reads: the child's own four steps (Letter Explorer, Word Builder, Sentence Reader, Story Reader).
 * label and short carry the step name; band is only a colour hint. stepNumber, name, skill and plain come from servers that know the
 * four steps; a server from before that change leaves them out and sends the school's words in label and short instead.
 */
export type ParentLevel = {
  band: string;
  label: string;
  short: string;
  /** For example "Step 2 of 4: Sounding Out Words", or null before the first check. */
  step: string | null;
  /** 1 to 4, or null before the first check. Undefined means an older server. */
  stepNumber?: number | null;
  name?: string;
  skill?: string | null;
  /** One sentence in a parent's words. */
  plain?: string;
};

/** One of the parent's children, as every Parent screen lists them. */
export type ParentChild = {
  id: number;
  firstName: string;
  name: string;
  grade: string | null;
  className: string | null;
  code: string;
  /** The character the parent chose (an animal picture). */
  avatar: string | null;
  /** The child's latest reading was flagged for extra support. */
  flagged: boolean;
  level: ParentLevel;
};

export type ParentSession = {
  id: number;
  title: string;
  source: 'Teacher' | 'Parent' | string;
  accuracy: number | null;
  wcpm: number | null;
  flagged: boolean;
  /** The step the child moved to with this reading, when it changed. */
  moved: string | null;
  /** The same as a sentence: "moved up to Sentence Reader". Missing on an older server. */
  movedText?: string | null;
  day: string;
  at: string;
};

export type ChildWeek = {
  dayStreak: number;
  weeklyCount: number;
  weeklyTarget: number;
  weeklyLeft: number;
  weeklyMet: boolean;
  badgesEarned: number;
  badgesTotal: number;
  latestBadges: { name: string; icon: string }[];
};

export type SourceSplit = { teacher: { count: number; average: number | null }; parent: { count: number; average: number | null } };

export type ParentHome = {
  children: ParentChild[];
  selected: number | null;
  unread: number;
  child:
    | (ParentChild & {
        points: number;
        wcpm: number | null;
        summary: ChildWeek;
        sources: SourceSplit;
        recent: ParentSession[];
      })
    | null;
};

export type ParentChildRow = ParentChild & { dayStreak: number; relationship: string | null; creator: boolean };

export type ArchivedChild = { id: number; firstName: string; archivedAt: string | null };

export type ParentProgress = {
  children: ParentChild[];
  selected: number | null;
  child:
    | (ParentChild & {
        level: ParentLevel & { plain: string };
        home: { say: string; tip: string; code: string; codeText: string; early: boolean; examples: string[]; words: string[] } | null;
        summary: ChildWeek;
        sources: SourceSplit;
        readings: number;
        trend: (number | null)[];
        history: ParentSession[];
      })
    | null;
};

export type ParentListing = {
  id: number;
  title: string;
  grade: string;
  skill: string;
  level: Level | null;
  words: number | null;
  teacher: string | null;
  paid: boolean;
  price: string;
  unlocked: boolean;
  stars: number | null;
  ratings: number;
  mine: { rating: number; comment: string | null } | null;
  matchesLevel: boolean;
  matchesPattern: string | null;
  // Newer servers only: the kind of reading, the words (once unlocked for this child) and this parent's own receipt.
  type?: string;
  passage?: string | null;
  receipt?: DemoPayment | null;
};

/** One demo payment as the server describes it. No card or wallet detail exists. */
export type DemoPayment = {
  reference: string;
  activity: string;
  child: string;
  amount: string;
  word: string;
  status: 'pending' | 'paid' | 'cancelled' | 'expired' | 'failed';
  statusLabel: string;
  declined: boolean;
  method: string | null;
  date: string | null;
};

export type DemoOutcome = 'approve' | 'decline' | 'cancel';

export type ParentRepository = {
  children: ParentChild[];
  selected: number | null;
  filter: 'all' | 'free' | 'paid' | 'unlocked';
  best: boolean;
  hasMatching: boolean;
  listings: ParentListing[];
  // Which payment step the server runs now. An older server says nothing, which means the simulated step.
  payments?: { mode: 'off' | 'demo' | 'paymongo'; ready: boolean };
};

export type ParentAlert = {
  id: number;
  type: string;
  attention: boolean;
  message: string;
  read: boolean;
  childId: number | null;
  child: string | null;
  day: string;
  at: string;
};

export type ParentAlerts = { filter: 'all' | 'attention' | 'routine'; unread: number; alerts: ParentAlert[] };

export type ChildOptions = {
  grades: string[];
  avatars: string[];
  supports: { key: string; label: string }[];
  interests: { key: string; label: string }[];
};

export type NewChild = {
  first_name: string;
  middle_name?: string;
  last_name: string;
  suffix?: string;
  grade_level: string;
  avatar_id: string;
  supports: string[];
  interests: string[];
  pin: string;
  pin_confirmation: string;
  /** The parent's consent for the child's information (the Parent and Guardian Consent notice). Nothing is kept without it. */
  parent_consent: boolean;
};

const put = (body: unknown): RequestInit => ({ method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });

const withChild = (path: string, learnerId: number | null, more: Record<string, string> = {}) => {
  const params = new URLSearchParams(more);
  if (learnerId !== null) params.set('learner_id', String(learnerId));
  const qs = params.toString();
  return `${path}${qs ? `?${qs}` : ''}`;
};

export const parentHome = (learnerId: number | null) => request<ParentHome>(withChild('/api/parent/home', learnerId));

/** `archived` lists the children this family archived (older servers send none). */
export const parentChildren = () => request<{ children: ParentChildRow[]; archived?: ArchivedChild[] }>('/api/parent/children');

export const parentChildOptions = () => request<ChildOptions>('/api/parent/children/options');

export const addChild = (body: NewChild) => request<{ child: ParentChild; message: string }>('/api/parent/children', json(body));

export const linkChild = (body: { learner_code: string; pin: string; relationship: string; guardian_confirm: boolean }) =>
  request<{ child: ParentChild; message: string }>('/api/parent/children/link', json(body));

export const childCard = (id: number) => request<{ name: string; firstName: string; code: string; qrSvg: string; hasCheck?: boolean; words?: number | null }>(`/api/parent/children/${id}/card`);
export const childWords = (id: number) => request<ChildWords>(`/api/parent/children/${id}/words`);
/** A guardian may change the list only while the child has no teacher (the server holds that rule). */
export const changeChildWord = (id: number, wordId: number, change: 'remove' | 'restore') =>
  request<ChildWords>(`/api/parent/children/${id}/words/${wordId}/${change}`, { method: 'POST' });

/** "Why this step": the first reading check explained, in the parent's language (the server's App\Support\CheckExplanation). */
export const childCheck = (id: number) => request<{ check: CheckWhy | null }>(`/api/parent/children/${id}/check`);

export type CheckBand = 'easy' | 'just' | 'hard';

export type CheckMeasure = { score: string; math: string; scale: { band: CheckBand; label: string; range: string; here: boolean }[] };

export type CheckStory = {
  grade: number;
  title: string;
  sub: string;
  band: CheckBand;
  bandLabel: string;
  words: CheckMeasure;
  questions: (CheckMeasure & { items: { kind: string; question: string; chose: string; correct: boolean; verdict: string; lookedBack: string | null }[] }) | null;
  missedTitle: string;
  missed: { word: string; note: string }[];
  stopped: boolean;
};

export type CheckWhy = {
  eyebrow: string;
  title: string;
  stepNo: number;
  stepOf: string;
  step: string;
  line: string;
  starts: string;
  compare: string;
  headings: Record<'steps' | 'step' | 'can' | 'saw' | 'how' | 'wordsRight' | 'questionsRight' | 'lower' | 'seeQuestions' | 'next' | 'home' | 'homeNote' | 'legend' | 'close', string>;
  bands: Record<CheckBand, string>;
  rubric: { no: number; name: string; can: string; saw: string; here: boolean }[];
  parts: { title: string; sub: string; items: { text: string; missed: boolean; note: string | null }[]; score: string; math: string; leftOut: string | null; need: string; passed: boolean; status: string }[];
  stories: CheckStory[];
  notReached: string | null;
  next: string[];
  home: string[];
  basis: string;
};

/**
 * A guardian makes a new PIN for a child who forgot theirs. `generate` returns the PIN once in `pin` (null for `choose`, which the guardian
 * typed). A refusal is a 422 under `password` or `pin` in the website's words: a wrong password, three changes already made today, an easy PIN.
 */
export const resetChildPin = (id: number, body: { mode: 'generate' | 'choose'; password: string; pin?: string; pin_confirmation?: string }) =>
  request<{ pin: string | null; message: string }>(`/api/parent/children/${id}/pin`, json(body));

/** A guardian archives a child: hidden, signed out and kept. Nothing is deleted, and any linked guardian can restore. */
export const archiveChild = (id: number) => request<{ message: string }>(`/api/parent/children/${id}/archive`, { method: 'POST' });

export const restoreChild = (id: number) => request<{ message: string }>(`/api/parent/children/${id}/restore`, { method: 'POST' });

export const parentProgress = (learnerId: number | null) => request<ParentProgress>(withChild('/api/parent/progress', learnerId));

export const parentRepository = (learnerId: number | null, filter: 'all' | 'free' | 'paid' | 'unlocked', best: boolean) =>
  request<ParentRepository>(withChild('/api/parent/repository', learnerId, { filter, ...(best ? { best: '1' } : {}) }));

export const unlockListing = (listingId: number, learnerId: number) => request<{ message: string }>(`/api/parent/repository/${listingId}/unlock`, json({ learner_id: learnerId }));

/** Opens the demo checkout: the server makes (or finds again) a pending payment. Nothing is unlocked by this. */
export const startDemoPayment = (listingId: number, learnerId: number) =>
  request<{ payment: DemoPayment; methods: { key: string; name: string }[] }>(`/api/parent/repository/${listingId}/pay`, json({ learner_id: learnerId }));

/** The answer on the demo checkout. Only 'approve' unlocks, and the server checks the amount. */
export const answerDemoPayment = (reference: string, method: string, outcome: DemoOutcome) =>
  request<{ payment: DemoPayment }>(`/api/parent/payments/${reference}/demo/pay`, json({ method, outcome }));

export const paymentHistory = () => request<{ mode: string; payments: DemoPayment[] }>('/api/parent/payments');

export const rateListing = (listingId: number, learnerId: number, rating: number) =>
  request<{ message: string }>(`/api/parent/repository/${listingId}/rate`, json({ learner_id: learnerId, rating }));

export const parentAlerts = (filter: 'all' | 'attention' | 'routine') => request<ParentAlerts>(`/api/parent/alerts${filter === 'all' ? '' : `?filter=${filter}`}`);

export const markParentAlertRead = (id: number) => request<{ unread: number }>(`/api/parent/alerts/${id}/read`, json({}));

export const markAllParentAlertsRead = () => request<{ unread: number }>('/api/parent/alerts/read-all', json({}));

/** The parent's language and text size, the same choice as on the website. */
export type ParentPreferences = {
  language: string;
  textSize: string;
  languages: { key: string; label: string }[];
  textSizes: { key: string; label: string; scale: number }[];
};

export const parentPreferences = () => request<ParentPreferences>('/api/parent/preferences');

export const saveParentPreferences = (body: { language?: string; text_size?: string }) => request<ParentPreferences>('/api/parent/preferences', put(body));

export const teacherActivities = (query: { status?: ActivityStatus; tier?: Level | null; q?: string } = {}) => {
  const params = new URLSearchParams();
  if (query.status) params.set('status', query.status);
  if (query.tier) params.set('tier', query.tier);
  if (query.q?.trim()) params.set('q', query.q.trim());
  const qs = params.toString();
  return request<ActivityList>(`/api/teacher/activities${qs ? `?${qs}` : ''}`);
};

export const teacherActivity = (id: number) => request<ActivityPage>(`/api/teacher/activities/${id}`);

export const setActivityPicture = (id: number, body: { picture?: string; word_pictures?: boolean }) =>
  request<{ message: string }>(`/api/teacher/activities/${id}/picture`, json(body));
export const placeActivity = (id: number, level: Level | 'reject') => request<PlaceResult>(`/api/teacher/activities/${id}/place`, json({ level }));

export const restoreActivity = (id: number) => request<{ message: string; activity: ActivityRow }>(`/api/teacher/activities/${id}/restore`, json({}));

export const editActivity = (id: number, body: { title: string; instructions: string; passage_text: string; level?: Level | null }) =>
  request<{ message: string; activity: ActivityRow }>(`/api/teacher/activities/${id}`, put(body));

export const assignActivity = (id: number, target: { learner_id?: number; class_id?: number; group_tag?: string }) =>
  request<{ message: string }>(`/api/teacher/activities/${id}/assign`, json(target));

export const shareActivity = (id: number, body: { price_type: 'Free' | 'Paid'; price?: number }) =>
  request<{ message: string; credits: number }>(`/api/teacher/activities/${id}/share`, json(body));

export const generateOptions = () => request<GenerateOptions>('/api/teacher/activities/generate-options');

export const generateBasis = (classId: number, grade: string, activityType: string) =>
  // facts: the same findings as short label and value pairs (optional, so an older server is fine).
  request<{ ok: boolean; enough: boolean; lines: string[]; facts?: { k: string; v: string }[] }>(
    `/api/teacher/activities/basis?class_id=${classId}&grade_level=${encodeURIComponent(grade)}&activity_type=${encodeURIComponent(activityType)}`,
  );

export const generateActivities = (body: GenerateBody) => request<{ generation: GenerationStatus }>('/api/teacher/activities/generate', json(body));

export const generationStatus = (id: number) => request<GenerationStatus>(`/api/teacher/activities/generations/${id}`);

export const dismissGeneration = (id: number) => request<{ ok: boolean }>(`/api/teacher/activities/generations/${id}/dismiss`, json({}));

/** Wakes the sleeping activity writer as the Generate screen opens. Never throws. */
export const warmGenerator = () => {
  wake('generator');
  return request<null>('/api/teacher/activities/warm').catch(() => null);
};

export const assignToClass = (classId: number, activityId: number, readingBand?: string | null) =>
  request<{ message: string }>(`/api/teacher/classes/${classId}/assign`, json({ activity_id: activityId, reading_band: readingBand ?? null }));

export const teacherAlerts = (filter: 'all' | AlertKind = 'all') => request<AlertList>(`/api/teacher/alerts${filter === 'all' ? '' : `?filter=${filter}`}`);

export const markTeacherNewsRead = (id: number) => request<{ newsUnread: number }>(`/api/teacher/news/${id}/read`, json({}));

export const markAllTeacherNewsRead = () => request<{ newsUnread: number }>('/api/teacher/news/read-all', json({}));

export const markAlertHandled = (learnerId: number, kind: AlertKind) => request<{ message: string }>(`/api/teacher/alerts/${learnerId}/handled`, json({ kind }));

export const assignSuggested = (learnerId: number, kind: AlertKind, activityId: number) =>
  request<{ message: string }>(`/api/teacher/alerts/${learnerId}/assign`, json({ kind, activity_id: activityId }));

export const teacherAnalytics = (period: 'week' | 'month' | 'all', classId: number | null) =>
  request<AnalyticsOverview>(`/api/teacher/analytics?period=${period}&class=${classId ?? 'all'}`);

export const teacherPromotions = () => request<PromotionsData>('/api/teacher/promotions');

export const releaseLearner = (learnerId: number) => request<{ message: string }>(`/api/teacher/promotions/${learnerId}/release`, json({}));

export const claimLearner = (recordId: number, classId: number) => request<{ message: string }>(`/api/teacher/promotions/${recordId}/claim`, json({ class_id: classId }));

export const updateProfile = (body: { first_name: string; middle_initial?: string; last_name: string; suffix?: string; contact_number?: string }) =>
  request<{ message: string; account: Account }>('/api/auth/profile', put(body));

export const changePassword = (body: { current_password: string; password: string; password_confirmation: string }) =>
  request<{ message: string }>('/api/auth/profile/password', put(body));

/** Saves the person's own profile photo: an already shrunk JPEG, sent as plain bytes like a recording is. */
export function uploadProfilePhoto(bytes: Uint8Array) {
  const boundary = newBoundary();
  const body = buildMultipart([{ name: 'photo', filename: 'photo.jpg', type: 'image/jpeg', bytes }], boundary);
  return request<{ message: string; account: Account }>('/api/auth/profile/photo', {
    method: 'POST',
    headers: { 'Content-Type': `multipart/form-data; boundary=${boundary}` },
    body: body as unknown as BodyInit,
  });
}

/** Sends the teacher's own picture for a story: an already shrunk JPEG, with the tick that says they may use it. */
export function uploadActivityPhoto(id: number, bytes: Uint8Array) {
  const boundary = newBoundary();
  const body = buildMultipart(
    [
      { name: 'confirm', value: '1' },
      { name: 'photo', filename: 'picture.jpg', type: 'image/jpeg', bytes },
    ],
    boundary,
  );
  return request<{ message: string }>(`/api/teacher/activities/${id}/photo`, {
    method: 'POST',
    headers: { 'Content-Type': `multipart/form-data; boundary=${boundary}` },
    body: body as unknown as BodyInit,
  });
}

export const removeProfilePhoto = () => request<{ message: string; account: Account }>('/api/auth/profile/photo', { method: 'DELETE' });

/**
 * Downloads the person's own photo and returns it as a data address the app can draw, or null when it cannot be had. The photo is
 * private, so the request carries the sign in token. The app never uses the address the server printed (it may be configured with a
 * different public address); it asks this server's own API for its own photo.
 */
export async function fetchPhotoDataUri(photoUrl: string): Promise<string | null> {
  // The app asks for its own photo at its own API address (no id in it); the ?v= number only makes a new photo a new address.
  const version = /[?&]v=(\d+)/.exec(photoUrl)?.[1];
  return privateDataUri(`/api/auth/profile/photo${version ? `?v=${version}` : ''}`);
}

/**
 * A teacher's own story picture, the same way. Only the path the server gives for such a picture is asked for, so the sign in
 * token can never be sent anywhere else.
 */
export async function fetchStoryPhoto(path: string): Promise<string | null> {
  return /^\/api\/photos\/activity\/\d+(\?v=\d+)?$/.test(path) ? privateDataUri(path) : null;
}

async function privateDataUri(path: string): Promise<string | null> {
  const token = await getToken();
  const headers: Record<string, string> = { Accept: 'image/*' };
  if (token) headers.Authorization = `Bearer ${token}`;
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);
  try {
    const response = await fetch(`${API_URL}${path}`, { headers, signal: controller.signal });
    if (!response.ok) return null;
    const blob = await response.blob();
    return await new Promise<string | null>((resolve) => {
      const reader = new FileReader();
      reader.onloadend = () => resolve(typeof reader.result === 'string' ? reader.result : null);
      reader.onerror = () => resolve(null);
      reader.readAsDataURL(blob);
    });
  } catch {
    return null;
  } finally {
    clearTimeout(timer);
  }
}

/** What archiving the signed in account would do, in plain sentences. */
export const archiveInfo = () => request<{ lines: string[] }>('/api/auth/account/archive-info');

/** Archives the signed in Teacher's or Parent's own account. Every sign in goes with it; signing in again brings it back. */
export const archiveAccount = () => request<{ message: string }>('/api/auth/profile/archive', { method: 'POST' });

export const updateGrades = (body: { grades_mode: 'single' | 'multi'; grades_handled: string[]; grades_request_note?: string }) => request<{ message: string; account: Account }>('/api/auth/profile/grades', put(body));
/** A Teacher takes back their own open request for more grades. */
export const cancelGradeRequest = () => request<{ message: string; account: Account }>('/api/auth/profile/grades/cancel', json({}));

/** Why a sign in was refused (invalid_credentials, too_many_attempts, email_not_confirmed, admin_web_only...) and, for an unconfirmed email, which address. */
export function accountRefusal(e: unknown): { reason: string | null; email: string | null } {
  if (!(e instanceof ApiError)) return { reason: null, email: null };
  const body = e.body as { error?: string; email?: string | null } | null;
  return { reason: body?.error ?? null, email: body?.email ?? null };
}

/** Field by field messages from a failed sign up, keyed by the server's field names (first_name, email, password...). */
export function fieldErrors(e: unknown): Record<string, string> {
  if (!(e instanceof ApiError)) return {};
  const errors = (e.body as { errors?: Record<string, string[]> } | null)?.errors ?? {};
  return Object.fromEntries(Object.entries(errors).map(([key, messages]) => [key, messages[0]]));
}

export function home() {
  return request<Home>('/api/learner/dashboard');
}

/** Wakes the sleeping scoring service as a reading screen opens, so the first recording is not slow. */
export function warm() {
  wake('reader', 'recommender');
  return request<null>('/api/learner/warm');
}

export function activities() {
  return request<{ options: ActivityOption[] }>('/api/learner/activities');
}

export function activityDetail(id: number) {
  return request<ActivityDetail>(`/api/learner/activities/${id}`);
}

export function practiceTry(id: number, uri: string) {
  return uploadAudio<PracticeOutcome>(`/api/learner/activities/${id}/practice`, uri);
}

export function realReading(id: number, uri: string, answers?: string[]) {
  return uploadAudio<ReadingOutcome>(`/api/learner/activities/${id}/record`, uri, answers);
}

export function bookshelf() {
  // `library` is missing from a server that is older than this app.
  return request<{ books: Book[]; library?: LibraryBook[] }>('/api/learner/bookshelf');
}

export function bookDetail(id: number) {
  return request<BookDetail>(`/api/learner/bookshelf/${id}`);
}

export function rereadBook(id: number, uri: string) {
  return uploadAudio<RereadOutcome>(`/api/learner/bookshelf/${id}/reread`, uri);
}

export function games() {
  wake('reader');
  // `syllables=1` and `sounds=1` say this build has Syllable Steps and Sound Hunt, so the server may point the child to them.
  return request<GamesInfo>('/api/learner/games?syllables=1&sounds=1');
}

export function gameSyllables() {
  return request<SyllableLevels>('/api/learner/games/syllables');
}

export function gameSounds() {
  return request<SoundHuntData>('/api/learner/games/sounds');
}

export function gameWords() {
  return request<WordLevels>('/api/learner/games/words');
}

export function gameTrain() {
  return request<TrainLevels>('/api/learner/games/train');
}

export function gameSentences() {
  return request<SentenceLevels>('/api/learner/games/sentences');
}

export function finishGame(game: GameName, body: GameFinishBody) {
  return request<{ newBadges: { code: string; name: string; icon: string }[] }>(`/api/learner/games/${game}/finish`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  });
}

/** Balloon Pop: one spoken word. The answer is only ever heard, again or unavailable, never "wrong". */
export function checkWord(word: string, uri: string) {
  return uploadAudio<{ status: 'heard' | 'again' | 'unavailable' }>('/api/learner/games/check-word', uri, undefined, { word });
}

/** What the child read aloud in a game: a row of words or letters, or a sentence. */
export type ReadKind = 'row' | 'letters' | 'sentence';

/**
 * Something read aloud in a game. The answer is only ever heard, again or unavailable (never "wrong"), plus, for each word asked,
 * whether it was heard, so the game can show what went well and ask for the rest again. Nothing is kept.
 */
export function checkText(text: string, kind: ReadKind, uri: string) {
  return uploadAudio<{ status: 'heard' | 'again' | 'unavailable'; matched: boolean[] }>('/api/learner/games/check-text', uri, undefined, { text, kind });
}

/** Saves the child's text size choice (1 to 5) so it is the same on the website. */
export function setFontStep(step: number) {
  return request<{ ok: boolean }>('/api/learner/reading-preferences/font-step', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ step }),
  });
}

export function firstCheckPassage() {
  return request<DiagnosticPassage>('/api/learner/diagnostic/passage');
}

/** A story's answers travel with its recording. `with_questions` tells the server that this app asked them. */
export function firstCheckRecord(uri: string, quiz?: CheckAnswers) {
  if (!quiz) return uploadAudio<CheckOutcome>('/api/learner/diagnostic/record', uri);
  const fields: Record<string, string> = { with_questions: '1' };
  quiz.lookedBack.forEach((looked, i) => {
    fields[`looked_back[${i}]`] = looked ? '1' : '0';
  });
  return uploadAudio<CheckOutcome>('/api/learner/diagnostic/record', uri, quiz.answers, fields);
}

/**
 * Wakes the sleeping server as the sign in screen opens, so it is ready by the time the code and PIN are typed.
 * The free host sleeps after a quiet while. A plain page request that stays connected is what wakes it. Never throws.
 */
export function wakeServer() {
  // The answer is never read, so the browser preview does not need permission to see it (no-cors); a phone ignores this setting.
  fetch(`${API_URL}/up`, { mode: 'no-cors' }).catch(() => {});
}
