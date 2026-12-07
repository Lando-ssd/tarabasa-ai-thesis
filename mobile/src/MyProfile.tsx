import { useState, type ReactNode } from 'react';
import { KeyboardAvoidingView, View } from 'react-native';
import * as api from './api';
import { AccountAvatar } from './AccountAvatar';
import { Chips, Field, LegalLinks, Segmented } from './fields';
import { chooseProfilePhoto } from './profilePhoto';
import { TopBar } from './teacher/kit';
import { Avatar, Btn, H2, Notice, P, Panel, Screen, Small } from './ui';
import { s } from './scale';
import { colors, fonts, space } from './theme';
import { t } from './lang';

const GRADES = ['Grade 1', 'Grade 2', 'Grade 3'];

type Props = {
  account: api.Account;
  onBack: () => void;
  /** The server's new copy of the account after a change, so the rest of the app shows the new name. */
  onAccount: (account: api.Account) => void;
  /** Leave room for the bottom bar. */
  withTabBar?: boolean;
  /** Something to show at the very end, such as Log out for a Parent (a Teacher's is on the More menu). */
  extra?: ReactNode;
  /** Opens the screen that deletes this account (it says what would happen first). */
  onArchive?: () => void;
  /** A parent's language and text size. A teacher has no such choice. */
  onScreenSettings?: () => void;
};

/**
 * My profile, for a Teacher or a Parent: name and contact number, password, and (a Teacher) the grades they handle. The email and a
 * Teacher's school and employee ID are shown but not changed here, as on the website: the Admin checked them, so a change goes
 * through the Admin.
 */
export function MyProfile({ account, onBack, onAccount, withTabBar = true, extra, onArchive, onScreenSettings }: Props) {
  const teacher = account.role === 'teacher';

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding">
      <Screen withTabBar={withTabBar}>
        <TopBar title={t('My profile')} sub={account.email} onBack={onBack} />
        <View style={{ gap: space[16] }}>
          {onScreenSettings ? <Btn label={t('Language and text size')} tone="ghost" onPress={onScreenSettings} /> : null}
          <PhotoCard account={account} onAccount={onAccount} />
          <Details account={account} onAccount={onAccount} />
          {teacher ? <Grades account={account} onAccount={onAccount} /> : null}
          <Password />
          {teacher ? (
            <Panel style={{ gap: space[6] }}>
              <H2>School</H2>
              <P style={{ color: colors.ink, fontFamily: fonts.ui }}>{account.teacher?.schoolName}</P>
              <Small>Your school and employee ID were checked by the Admin, so they cannot be changed here. If something is wrong, ask the Admin.</Small>
            </Panel>
          ) : null}
          {onArchive ? (
            <Panel style={{ gap: space[6] }}>
              <H2>{t('Archive my account')}</H2>
              <Small>{t('Nothing is deleted. Sign in again to bring it back.')}</Small>
              <Btn label={t('Archive my account')} tone="ghost" icon="archive" onPress={onArchive} />
            </Panel>
          ) : null}
          <Panel style={{ gap: space[6] }}>
            <H2>{t('Privacy and terms')}</H2>
            <Small>{t('What TaraBasa AI keeps, what you agreed to, and how to ask for something to be removed. These open in your browser.')}</Small>
            <LegalLinks />
          </Panel>
          {extra}
        </View>
      </Screen>
    </KeyboardAvoidingView>
  );
}

function useSaver() {
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  async function run<T extends { message: string }>(work: () => Promise<T>, done?: (result: T) => void) {
    if (busy) return;
    setBusy(true);
    setMessage(null);
    setProblem(null);
    setErrors({});
    try {
      const result = await work();
      setMessage(result.message);
      done?.(result);
    } catch (e) {
      const fields = api.fieldErrors(e);
      setErrors(fields);
      if (!Object.keys(fields).length) setProblem(e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }
  return { busy, message, problem, errors, setErrors, run };
}

/**
 * The person's own profile photo. It is chosen from the phone's photos, cut to a square and shrunk on the phone, then saved on the
 * server, where only this person can ever open it. Nobody else sees it: not a child, a parent, a teacher or the Admin.
 */
function PhotoCard({ account, onAccount }: { account: api.Account; onAccount: (a: api.Account) => void }) {
  const [working, setWorking] = useState<null | 'choosing' | 'saving' | 'removing'>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const has = !!account.photoUrl;

  const choose = async () => {
    if (working) return;
    setMessage(null);
    setProblem(null);
    setWorking('choosing');
    try {
      const picked = await chooseProfilePhoto();
      if (picked.kind === 'cancelled') return;
      if (picked.kind === 'error') {
        setProblem(picked.message);
        return;
      }
      setWorking('saving');
      const result = await api.uploadProfilePhoto(picked.bytes);
      setMessage(result.message);
      onAccount(result.account);
    } catch (e) {
      const fields = api.fieldErrors(e);
      setProblem(fields.photo ?? (e instanceof Error ? e.message : t('Something went wrong. Please try again.')));
    } finally {
      setWorking(null);
    }
  };

  const remove = async () => {
    if (working) return;
    setMessage(null);
    setProblem(null);
    setWorking('removing');
    try {
      const result = await api.removeProfilePhoto();
      setMessage(result.message);
      onAccount(result.account);
    } catch (e) {
      setProblem(e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
    } finally {
      setWorking(null);
    }
  };

  return (
    <Panel style={{ gap: space[10] }}>
      <H2>{t('Profile photo')}</H2>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: space[16] }}>
        <AccountAvatar account={account} px={s(88)}>
          <Avatar name={account.firstName} px={s(88)} />
        </AccountAvatar>
        <Small style={{ flex: 1 }}>{t('Only you see your photo.')}</Small>
      </View>
      {message ? <Notice tone="good" text={message} /> : null}
      {problem ? <Notice text={problem} /> : null}
      <Btn
        label={working === 'saving' ? t('Saving your photo') : has ? t('Change photo') : t('Choose a photo')}
        icon={has ? 'pencil-simple' : 'plus'}
        onPress={choose}
        loading={working === 'choosing' || working === 'saving'}
        disabled={working === 'removing'}
      />
      {has ? <Btn label={t('Remove photo')} tone="ghost" icon="x" onPress={remove} loading={working === 'removing'} disabled={working === 'choosing' || working === 'saving'} /> : null}
      <Small>{t('A square picture works best.')}</Small>
    </Panel>
  );
}

function Details({ account, onAccount }: { account: api.Account; onAccount: (a: api.Account) => void }) {
  const [first, setFirst] = useState(account.firstName);
  const [mi, setMi] = useState(account.middleInitial ?? '');
  const [last, setLast] = useState(account.lastName);
  const [phone, setPhone] = useState(account.contactNumber ?? '');
  const sv = useSaver();

  const save = () => {
    const found: Record<string, string> = {};
    if (!first.trim()) found.first_name = t('Please type your first name.');
    if (!last.trim()) found.last_name = t('Please type your last name.');
    if (Object.keys(found).length) {
      sv.setErrors(found);
      return;
    }
    sv.run(() => api.updateProfile({ first_name: first.trim(), middle_initial: mi.trim(), last_name: last.trim(), contact_number: phone.trim() }), (r) => onAccount(r.account));
  };

  return (
    <Panel style={{ gap: space[10] }}>
      <H2>{t('Your details')}</H2>
      <Field label={t('First name')} value={first} onChangeText={setFirst} error={sv.errors.first_name} autoComplete="given-name" />
      <Field label={t('Middle initial (optional)')} value={mi} onChangeText={setMi} error={sv.errors.middle_initial} maxLength={5} autoCapitalize="characters" />
      <Field label={t('Last name')} value={last} onChangeText={setLast} error={sv.errors.last_name} autoComplete="family-name" />
      <Field label={t('Contact number (optional)')} value={phone} onChangeText={setPhone} error={sv.errors.contact_number} keyboardType="phone-pad" maxLength={30} />
      {sv.message ? <Notice tone="info" text={sv.message} /> : null}
      {sv.problem ? <Notice text={sv.problem} /> : null}
      <Btn label={t('Save details')} onPress={save} loading={sv.busy} />
    </Panel>
  );
}

function Grades({ account, onAccount }: { account: api.Account; onAccount: (a: api.Account) => void }) {
  const current = account.teacher?.grades ?? [];
  const pending = account.teacher?.gradesPending ?? null;
  const decision = account.teacher?.gradesDecision ?? null;
  const start = pending?.grades ?? current;
  const [mode, setMode] = useState<'single' | 'multi'>(start.length > 1 ? 'multi' : 'single');
  const [grades, setGrades] = useState<string[]>(start);
  const [note, setNote] = useState(pending?.note ?? '');
  const [local, setLocal] = useState<string | null>(null);
  const sv = useSaver();

  // Adding a grade is checked by the Admin with the school, so the note is asked for only then. Taking one away applies at once.
  const adding = grades.some((g) => !current.includes(g));

  const toggle = (g: string) => {
    setLocal(null);
    setGrades((cur) => (mode === 'single' ? [g] : cur.includes(g) ? cur.filter((x) => x !== g) : [...cur, g].sort()));
  };
  const choose = (m: 'single' | 'multi') => {
    setMode(m);
    setLocal(null);
    setGrades((cur) => (m === 'single' ? cur.slice(0, 1) : cur));
  };

  const save = () => {
    if (mode === 'single' && grades.length !== 1) return setLocal('Pick the one grade you handle.');
    if (mode === 'multi' && grades.length < 2) return setLocal('Tick at least two grades, or choose One grade.');
    sv.run(() => api.updateGrades({ grades_mode: mode, grades_handled: grades, grades_request_note: adding ? note.trim() : undefined }), (r) => onAccount(r.account));
  };

  const cancel = () => sv.run(() => api.cancelGradeRequest(), (r) => onAccount(r.account));

  return (
    <Panel style={{ gap: space[10] }}>
      <H2>Grades you handle</H2>
      <Small>Handled now: {current.join(', ') || 'none yet'}</Small>

      {pending ? (
        <>
          <Notice tone="info" text={`Waiting for the Admin. You asked to handle ${pending.grades.join(' and ')}. The Admin checks it with your school first. Until it is approved you can open classes for ${current.join(', ')} only.`} />
          {pending.note ? <Small>Your note: {pending.note}</Small> : null}
          <Btn label="Cancel this request" tone="ghost" compact onPress={cancel} loading={sv.busy} />
        </>
      ) : decision ? (
        <Notice tone={decision.approved ? 'good' : 'info'} text={decision.message} />
      ) : null}

      <Segmented
        options={[
          { key: 'single', label: 'One grade' },
          { key: 'multi', label: 'More than one' },
        ]}
        value={mode}
        onChange={choose}
      />
      <Chips label="Grades you handle" options={GRADES} picked={grades} onToggle={toggle} />
      {local || sv.errors.grades_handled ? <Small style={{ color: colors.bad }}>{local ?? sv.errors.grades_handled}</Small> : <Small>Every class holds one grade only. With more than one grade you make a separate class for each.</Small>}

      {adding ? (
        <Field
          label="Who at your school can confirm this?"
          value={note}
          onChangeText={setNote}
          lines={3}
          maxLength={300}
          placeholder="For example: Mrs. Cruz, the school head, gave me Grade 2 this school year."
          error={sv.errors.grades_request_note}
          hint="Adding a grade is checked by the Admin with your school, because the school head assigns who teaches which grade."
        />
      ) : (
        <Small>Taking a grade away applies at once. Adding a grade is checked by the Admin with your school.</Small>
      )}

      {sv.message ? <Notice tone="info" text={sv.message} /> : null}
      {sv.problem ? <Notice text={sv.problem} /> : null}
      <Btn label={adding ? (pending ? 'Send a different request' : 'Ask the Admin') : 'Save grades'} onPress={save} loading={sv.busy} />
    </Panel>
  );
}

function Password() {
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [again, setAgain] = useState('');
  const [local, setLocal] = useState<Record<string, string>>({});
  const sv = useSaver();

  const save = () => {
    const found: Record<string, string> = {};
    if (!current) found.current_password = t('Type your current password.');
    if (next.length < 8) found.password = t('Use at least 8 characters.');
    else if (next !== again) found.password_confirmation = t('The two new passwords are not the same.');
    setLocal(found);
    if (Object.keys(found).length) return;
    sv.run(
      () => api.changePassword({ current_password: current, password: next, password_confirmation: again }),
      () => {
        setCurrent('');
        setNext('');
        setAgain('');
      },
    );
  };

  const err = (k: string) => local[k] || sv.errors[k] || (k === 'password' ? sv.errors.password_confirmation : undefined);

  return (
    <Panel style={{ gap: space[10] }}>
      <H2>{t('Change your password')}</H2>
      <Field label={t('Current password')} value={current} onChangeText={setCurrent} password error={err('current_password')} autoComplete="current-password" />
      <Field label={t('New password')} value={next} onChangeText={setNext} password error={err('password')} hint={t('At least 8 characters.')} autoComplete="new-password" />
      <Field label={t('Confirm new password')} value={again} onChangeText={setAgain} password error={local.password_confirmation} autoComplete="new-password" />
      {sv.message ? <Notice tone="info" text={sv.message} /> : null}
      {sv.problem ? <Notice text={sv.problem} /> : null}
      <Btn label={t('Change password')} onPress={save} loading={sv.busy} />
    </Panel>
  );
}
