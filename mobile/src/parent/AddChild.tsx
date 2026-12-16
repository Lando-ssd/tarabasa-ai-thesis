import { useState, type ReactNode } from 'react';
import { KeyboardAvoidingView, Pressable, StyleSheet, Text as PlainText, View } from 'react-native';
import * as api from '../api';
import { Chips, Consent, Field, SuffixPicker } from '../fields';
import { LEGAL_URLS } from '../config';
import { Btn, IconBtn, Notice, P, Screen, Small } from '../ui';
import { Loading, TopBar, useLoad } from '../teacher/kit';
import { Meter } from './kit';
import { colors, fonts, space } from '../theme';
import { s } from '../scale';
import { t, Text } from '../lang';

// Four steps, the same questions as the website's wizard, one idea on each screen: who the child is, a character, what helps them,
// and a 4 digit PIN. The parent does not say how the child reads: the level comes only from the child's own first reading check.
const STEPS = ['About your child', 'Choose a character', 'What helps them', 'Set a PIN'];

/** Letters (any language), spaces, hyphens and apostrophes only: the same rule the server enforces, for quick feedback. */
const NAME = /^[\p{L}\s'-]+$/u;
const LAST_NAME = /^[\p{L}\s'-]+(,?\s+(jr|sr)\.)?$/iu;

/** The same two rules the server has for a child's PIN (App\Support\PinRules): not four of the same number, not a straight run. */
function easyPin(pin: string): string | null {
  if (new Set(pin).size === 1) return t('Choose a PIN that is not four of the same number, like 1111.');
  const d = pin.split('').map(Number);
  const up = d.every((v, i) => i === 0 || v === d[i - 1] + 1);
  const down = d.every((v, i) => i === 0 || v === d[i - 1] - 1);
  return up || down ? t('Choose a PIN that is not a run of numbers, like 1234 or 4321.') : null;
}

/** Which step a field's message belongs to, so a refusal from the server brings the parent to the right screen. */
const STEP_OF: Record<string, number> = {
  first_name: 0, middle_name: 0, last_name: 0, grade_level: 0,
  avatar_id: 1,
  supports: 2, interests: 2,
  pin: 3, pin_confirmation: 3, parent_consent: 3,
};

type Props = { onBack: () => void; onDone: () => void; onCard: (child: api.ParentChild) => void };

/** Add a child. When it is saved, the child's Learner Code is shown at once, with the QR card a teacher can scan. */
export function AddChild({ onBack, onDone, onCard }: Props) {
  const { data: o, error, reload } = useLoad(() => api.parentChildOptions());
  const [step, setStep] = useState(0);
  const [first, setFirst] = useState('');
  const [mi, setMi] = useState('');
  const [last, setLast] = useState('');
  const [suffix, setSuffix] = useState('');
  const [grade, setGrade] = useState<string | null>(null);
  const [avatar, setAvatar] = useState<string | null>(null);
  const [supports, setSupports] = useState<string[]>([]);
  const [interests, setInterests] = useState<string[]>([]);
  const [pin, setPin] = useState('');
  const [again, setAgain] = useState('');
  const [agreed, setAgreed] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [made, setMade] = useState<api.ParentChild | null>(null);

  const clear = (key: string) => setErrors((e) => ({ ...e, [key]: '' }));
  const toggle = (list: string[], set: (v: string[]) => void, key: string) => set(list.includes(key) ? list.filter((x) => x !== key) : [...list, key]);

  if (made) {
    return (
      <Screen
        withTabBar
        anchor="content"
        footer={
          <View style={{ gap: space[8] }}>
            <Btn label={t('Show the card')} icon="qr-code" onPress={() => onCard(made)} />
            <Btn label={t('Done')} tone="ghost" onPress={onDone} />
          </View>
        }
      >
        <View style={st.done}>
          <Text maxFontSizeMultiplier={1.2} style={st.doneTitle}>
            {t(':name is ready!', { name: made.firstName })}
          </Text>
          <P style={{ textAlign: 'center' }}>{t('Their Learner Code is below. :name signs in with this code and the PIN you just set, or with the QR card.', { name: made.firstName })}</P>
          <Text selectable style={st.code}>
            {made.code}
          </Text>
          <Small style={{ textAlign: 'center' }}>{t('Keep the PIN private. A teacher only needs the code, never the PIN.')}</Small>
        </View>
      </Screen>
    );
  }

  if (!o) {
    return (
      <Screen withTabBar header={<IconBtn icon="caret-left" label={t('Back')} onPress={onBack} />}>
        <Loading error={error} onRetry={reload} text="Getting ready" />
      </Screen>
    );
  }

  /** The checks the website makes on each step, so the parent hears about a mistake on the step it is on. */
  function check(at: number): Record<string, string> {
    const found: Record<string, string> = {};
    if (at === 0) {
      if (!first.trim()) found.first_name = t('Please type their first name.');
      else if (!NAME.test(first)) found.first_name = t('A name has letters only, no numbers.');
      if (!last.trim()) found.last_name = t('Please type their last name.');
      else if (!LAST_NAME.test(last.trim())) found.last_name = t('A name has letters only, no numbers.');
      if (!grade) found.grade_level = t('Pick their grade.');
    }
    if (at === 1 && !avatar) found.avatar_id = t('Choose a character.');
    if (at === 3) {
      if (!/^\d{4}$/.test(pin)) found.pin = t('The PIN is 4 digits.');
      else if (easyPin(pin)) found.pin = easyPin(pin) as string;
      else if (pin !== again) found.pin_confirmation = t('The two PINs are not the same.');
      if (!agreed) found.parent_consent = t("Please tick the box to confirm you are this child's parent or guardian and you agree, or we cannot add the child.");
    }
    return found;
  }

  async function next() {
    if (busy) return;
    const found = check(step);
    setErrors(found);
    if (Object.keys(found).length) return;
    if (step < STEPS.length - 1) {
      setStep(step + 1);
      return;
    }

    setBusy(true);
    setProblem(null);
    try {
      const done = await api.addChild({
        first_name: first.trim(),
        ...(mi.trim() ? { middle_name: mi.trim() } : {}),
        last_name: last.trim(),
        ...(suffix ? { suffix } : {}),
        grade_level: grade!,
        avatar_id: avatar!,
        supports,
        interests,
        pin,
        pin_confirmation: again,
        parent_consent: true,
      });
      setMade(done.child);
    } catch (e) {
      const fields = api.fieldErrors(e);
      setErrors(fields);
      const where = Object.keys(fields).map((k) => STEP_OF[k] ?? 0);
      if (where.length) setStep(Math.min(...where));
      else setProblem(e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }

  const last_ = step === STEPS.length - 1;

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding">
      <Screen
        withTabBar
        header={<IconBtn icon="caret-left" label={step === 0 ? t('Back') : t('Previous step')} onPress={() => (step === 0 ? onBack() : setStep(step - 1))} />}
        footer={<Btn label={last_ ? t('Add my child') : t('Next')} onPress={next} loading={busy} />}
      >
        <View style={{ gap: space[12], paddingTop: space[8] }}>
          <View style={{ gap: space[6] }}>
            <Small>
              {t('Step :n of :total', { n: step + 1, total: STEPS.length })}
            </Small>
            <Meter value={step + 1} max={STEPS.length} />
            <TopBar title={t(STEPS[step])} />
          </View>

          {step === 0 ? (
            <>
              <Field label={t('First name')} value={first} onChangeText={(v) => (clear('first_name'), setFirst(v))} error={errors.first_name} autoComplete="off" />
              <Field label={t('Middle name (optional)')} value={mi} onChangeText={setMi} error={errors.middle_name} />
              <Field label={t('Last name')} value={last} onChangeText={(v) => (clear('last_name'), setLast(v))} error={errors.last_name} />
              <SuffixPicker label={t('Suffix (optional)')} value={suffix} onChange={setSuffix} />
              <Block title={t('Grade')} error={errors.grade_level}>
                <Chips label={t('Grade')} show={(g) => t(g)} options={o.grades} picked={grade ? [grade] : []} onToggle={(g) => (clear('grade_level'), setGrade(g))} />
              </Block>
            </>
          ) : null}

          {step === 1 ? (
            <>
              <P>{t('Pick a character for :name.', { name: first.trim() || t('your child') })}</P>
              <View style={st.grid} accessibilityRole="radiogroup">
                {o.avatars.map((a) => {
                  const on = a === avatar;
                  return (
                    <Pressable key={a} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={`${t('Character')} ${a}`} onPress={() => (clear('avatar_id'), setAvatar(a))} style={[st.avatar, on && st.avatarOn]}>
                      <PlainText style={st.avatarText}>{a}</PlainText>
                    </Pressable>
                  );
                })}
              </View>
              {errors.avatar_id ? <Small style={{ color: colors.bad }}>{errors.avatar_id}</Small> : null}
            </>
          ) : null}

          {step === 2 ? (
            <>
              <Block title={t('What helps most (choose any)')} hint={t('These switch on supports such as voice help.')}>
                <Chips label={t('What helps most')} show={(label) => t(label)} options={o.supports.map((x) => x.label)} picked={o.supports.filter((x) => supports.includes(x.key)).map((x) => x.label)} onToggle={(label) => toggle(supports, setSupports, o.supports.find((x) => x.label === label)!.key)} />
              </Block>
              <Block title={t('Topics they like (choose any)')}>
                <Chips label={t('Topics they like')} show={(label) => t(label)} options={o.interests.map((x) => x.label)} picked={o.interests.filter((x) => interests.includes(x.key)).map((x) => x.label)} onToggle={(label) => toggle(interests, setInterests, o.interests.find((x) => x.label === label)!.key)} />
              </Block>
            </>
          ) : null}

          {step === 3 ? (
            <>
              <P>{t(':name uses this PIN, with their Learner Code or card, to open their own app. Choose 4 digits and keep them private. Not four of the same number (1111) and not a run (1234 or 4321).', { name: first.trim() || t('Your child') })}</P>
              <Field label="PIN" value={pin} onChangeText={(v) => (clear('pin'), setPin(v.replace(/\D/g, '').slice(0, 4)))} keyboardType="number-pad" maxLength={4} password error={errors.pin} />
              <Field label={t('Confirm PIN')} value={again} onChangeText={(v) => (clear('pin_confirmation'), setAgain(v.replace(/\D/g, '').slice(0, 4)))} keyboardType="number-pad" maxLength={4} password error={errors.pin_confirmation} />
              {/* The parent's consent for the child's information. What it covers is on the Parent and Guardian Consent page; nothing is kept without it. */}
              <View style={{ gap: space[8], marginTop: space[8] }}>
                <Text maxFontSizeMultiplier={1.25} style={st.label}>
                  Before we save
                </Text>
                <P>
                  You are giving us information about {first.trim() || 'your child'}: their name, grade, what helps them, and the results of their reading check and readings. Their voice is sent to be scored and is deleted as soon as it has been scored. You, any other guardian, and the teacher of a class they join can see their progress.
                </P>
                <Consent
                  checked={agreed}
                  onChange={(v) => (setAgreed(v), clear('parent_consent'))}
                  error={errors.parent_consent}
                  parts={[
                    "I am this child's parent or legal guardian, and I agree to TaraBasa AI keeping and using my child's information as described in the ",
                    { label: 'Parent and Guardian Consent', url: LEGAL_URLS.consent },
                    ' notice and the ',
                    { label: 'Privacy Policy', url: LEGAL_URLS.privacy },
                    '.',
                  ]}
                />
              </View>
            </>
          ) : null}

          {problem ? <Notice text={problem} /> : null}
        </View>
      </Screen>
    </KeyboardAvoidingView>
  );
}

function Block({ title, hint, error, children }: { title: string; hint?: string; error?: string; children: ReactNode }) {
  return (
    <View style={{ gap: space[6] }}>
      <Text maxFontSizeMultiplier={1.25} style={st.label}>
        {title}
      </Text>
      {children}
      {error ? <Small style={{ color: colors.bad }}>{error}</Small> : hint ? <Small>{hint}</Small> : null}
    </View>
  );
}

const st = StyleSheet.create({
  label: { fontFamily: fonts.uiBold, fontSize: s(13), letterSpacing: s(0.8), textTransform: 'uppercase', color: colors.slate },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: space[10], justifyContent: 'center' },
  avatar: { width: s(72), height: s(72), borderRadius: s(36), backgroundColor: colors.sky, alignItems: 'center', justifyContent: 'center', borderWidth: 3, borderColor: 'transparent' },
  avatarOn: { borderColor: colors.orange, backgroundColor: colors.orangeSoft },
  avatarText: { fontSize: s(38), lineHeight: s(48) },
  done: { alignItems: 'center', gap: space[12], paddingVertical: space[20] },
  doneTitle: { fontFamily: fonts.display, fontSize: s(30), lineHeight: s(38), color: colors.orange, textAlign: 'center' },
  code: { fontFamily: fonts.display, fontSize: s(36), lineHeight: s(44), color: colors.ink, letterSpacing: s(1) },
});
