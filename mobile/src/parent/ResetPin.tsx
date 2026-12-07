import { useState } from 'react';
import { KeyboardAvoidingView, StyleSheet, View } from 'react-native';
import * as api from '../api';
import { Field, Segmented } from '../fields';
import { Btn, IconBtn, Notice, P, Panel, Screen, Small } from '../ui';
import { TopBar } from '../teacher/kit';
import { ChildFace } from './kit';
import { colors, fonts, space } from '../theme';
import { s } from '../scale';
import { t, Text } from '../lang';

type Mode = 'generate' | 'choose';

/**
 * A child forgot their PIN, and a guardian makes a new one. Two ways: the app makes one (shown once, in big numbers to read out), or the
 * guardian chooses one. Either way the guardian types their own password again, so a child holding a parent's unlocked phone cannot do it.
 *
 * Every real rule is on the server (a linked guardian only, three changes a day, no easy PINs, a PIN different from the old one, the old PIN
 * stops at once and the child is signed out): this screen only asks nicely and shows the server's words. The checks here are for speed.
 */
export function ResetPin({ child, onBack, onDone }: { child: api.ParentChild; onBack: () => void; onDone: () => void }) {
  const [mode, setMode] = useState<Mode>('generate');
  const [pin, setPin] = useState('');
  const [again, setAgain] = useState('');
  const [password, setPassword] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [made, setMade] = useState<{ pin: string | null; message: string } | null>(null);

  const first = child.firstName;
  const clear = (field: string) => setErrors((e) => ({ ...e, [field]: '' }));

  async function submit() {
    if (busy) return;
    const found: Record<string, string> = {};
    if (mode === 'choose') {
      if (!/^\d{4}$/.test(pin)) found.pin = t('The PIN must be exactly 4 numbers.');
      else if (again !== pin) found.pin_confirmation = t('The two PINs are not the same.');
    }
    if (!password) found.password = t('Type your password, so we know it is you.');
    setErrors(found);
    setError(null);
    if (Object.keys(found).length) return;

    setBusy(true);
    try {
      const result = await api.resetChildPin(child.id, mode === 'choose' ? { mode, password, pin, pin_confirmation: again } : { mode, password });
      // Nothing about the PIN stays in this screen's memory longer than it must.
      setPin('');
      setAgain('');
      setPassword('');
      setMade(result);
    } catch (e) {
      const fields = api.fieldErrors(e);
      setErrors(fields);
      setPassword('');
      if (!Object.keys(fields).length) setError(e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }

  if (made) {
    const digits = made.pin ? made.pin.split('') : [];
    return (
      <Screen withTabBar anchor="content" footer={<Btn label={t('Done')} onPress={onDone} />}>
        <View style={{ gap: space[12], paddingVertical: space[8] }}>
          <TopBar title={t(":name's new PIN", { name: first })} right={<ChildFace child={child} px={s(52)} />} />
          {digits.length ? (
            <View style={st.digits} accessible accessibilityLabel={`${t('New PIN')}: ${digits.join(' ')}`}>
              {digits.map((d, i) => (
                <View key={i} style={st.digit}>
                  <Text maxFontSizeMultiplier={1.2} style={st.digitText}>
                    {d}
                  </Text>
                </View>
              ))}
            </View>
          ) : null}
          <Notice
            tone="info"
            text={digits.length ? `${t('Tell :name now, or write it down.', { name: first })} ${t('For safety, TaraBasa cannot show this PIN again.')}` : t('Tell :name the PIN you chose. TaraBasa cannot show it again.', { name: first })}
          />
          <Panel style={{ gap: space[6] }}>
            <P>{t('The old PIN does not work any more.')}</P>
            <P>{t(':name is signed out on any other device.', { name: first })}</P>
            <P>{t(':name can type the new PIN right away.', { name: first })}</P>
          </Panel>
        </View>
      </Screen>
    );
  }

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding">
      <Screen
        withTabBar
        anchor="content"
        header={<IconBtn icon="caret-left" label={t('Back')} onPress={onBack} />}
        footer={<Btn label={mode === 'choose' ? t('Save new PIN') : t('Make a new PIN')} onPress={submit} loading={busy} />}
      >
        <View style={{ gap: space[10], paddingVertical: space[8] }}>
          <TopBar title={t('New PIN for :name', { name: first })} sub={t('Forgot the PIN?')} right={<ChildFace child={child} px={s(52)} />} />
          <P>{t('Make a new one. The old PIN stops working right away.')}</P>

          <Segmented<Mode>
            options={[
              { key: 'generate', label: t('Make one for me') },
              { key: 'choose', label: t("I'll choose one") },
            ]}
            value={mode}
            onChange={(next) => {
              setMode(next);
              setErrors({});
              setError(null);
            }}
          />
          <Small>{mode === 'generate' ? t('We pick a random PIN and show it once.') : t('Four numbers :name can remember.', { name: first })}</Small>

          {mode === 'choose' ? (
            <>
              <Field label={t('New PIN')} value={pin} onChangeText={(v) => (clear('pin'), setPin(v.replace(/\D/g, '').slice(0, 4)))} keyboardType="number-pad" maxLength={4} password error={errors.pin} />
              <Field
                label={t('Confirm PIN')}
                value={again}
                onChangeText={(v) => (clear('pin_confirmation'), setAgain(v.replace(/\D/g, '').slice(0, 4)))}
                keyboardType="number-pad"
                maxLength={4}
                password
                error={errors.pin_confirmation}
                hint={t('Not allowed: four of the same number (1111) or a run (1234, 4321), or the PIN :name has now.', { name: first })}
              />
            </>
          ) : errors.pin ? (
            <Notice text={errors.pin} />
          ) : null}

          <Field label={t('Your TaraBasa password')} value={password} onChangeText={(v) => (clear('password'), setPassword(v))} password autoCapitalize="none" autoComplete="current-password" error={errors.password} hint={t('So we know it is you.')} />

          {error ? <Notice text={error} /> : null}
          <Small>{t('You can make up to 3 new PINs a day for each child. The other guardians are told when a PIN changes.')}</Small>
        </View>
      </Screen>
    </KeyboardAvoidingView>
  );
}

const st = StyleSheet.create({
  digits: { flexDirection: 'row', gap: space[10], justifyContent: 'center', paddingVertical: space[8] },
  digit: { width: s(58), height: s(74), borderRadius: s(16), backgroundColor: colors.sky, borderWidth: 2, borderColor: colors.sky2, borderBottomWidth: s(5), alignItems: 'center', justifyContent: 'center' },
  digitText: { fontFamily: fonts.display, fontSize: s(40), lineHeight: s(50), color: colors.blueDark },
});
