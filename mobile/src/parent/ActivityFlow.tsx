import { useEffect, useState, type ReactNode } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import * as api from '../api';
import { Segmented } from '../fields';
import { Btn, Busy, Icon, Notice, P, Small } from '../ui';
import { TonePill, type Tone } from '../teacher/kit';
import { Sheet } from '../teacher/ClassDanger';
import { colors, fonts, size, space } from '../theme';
import { s } from '../scale';
import { t, Text } from '../lang';

/**
 * Everything that opens from a shared activity, in ONE sheet whose contents change: the activity itself (its words once unlocked
 * for this child, this parent's receipt, a rating), the demo checkout (pretend money: choose, pay, result) and the payment
 * history. The rules are all on the server (ParentRepositoryService and PaymentService, shared with the website): only an
 * approved demo payment unlocks. There is no box to type a card or wallet number, and nothing goes to any other company.
 */

export type FlowView = { kind: 'detail'; id: number } | { kind: 'checkout'; id: number } | { kind: 'history' } | null;

export type PayMode = 'off' | 'demo' | 'paymongo';

type Props = {
  view: FlowView;
  setView: (v: FlowView) => void;
  listing: api.ParentListing | null;
  learnerId: number;
  first: string;
  mode: PayMode;
  busy: boolean;
  problem: string | null;
  onUnlock: (listing: api.ParentListing) => void;
  onRate: (listing: api.ParentListing, stars: number) => void;
  /** A payment changed something (paid, or a new record): the list asks the server again. */
  onPaid: () => void;
};

const OUTCOMES: { key: api.DemoOutcome; label: string }[] = [
  { key: 'approve', label: 'Approved' },
  { key: 'decline', label: 'Declined' },
  { key: 'cancel', label: 'Cancelled' },
];

const STATUS_TONE: Record<string, Tone> = { paid: 'green', pending: 'amber', cancelled: 'grey', expired: 'grey', failed: 'red' };

const words = (e: unknown) => {
  const fields = api.fieldErrors(e);
  return fields.unlock ?? fields.method ?? (e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
};

/** The server names a mistake pattern in small letters ("word endings"); the list of words has it with a capital. */
export function patternWords(pattern: string): string {
  return t(pattern.charAt(0).toUpperCase() + pattern.slice(1)).toLowerCase();
}

export function ActivityFlow({ view, setView, listing, learnerId, first, mode, busy, problem, onUnlock, onRate, onPaid }: Props) {
  const [payment, setPayment] = useState<api.DemoPayment | null>(null);
  const [methods, setMethods] = useState<{ key: string; name: string }[]>([]);
  const [method, setMethod] = useState<string | null>(null);
  const [outcome, setOutcome] = useState<api.DemoOutcome>('approve');
  const [step, setStep] = useState<'choose' | 'pay' | 'result'>('choose');
  const [working, setWorking] = useState(false);
  const [failed, setFailed] = useState<string | null>(null);
  const [attempt, setAttempt] = useState(0);
  const [history, setHistory] = useState<api.DemoPayment[] | null>(null);

  const kind = view?.kind ?? null;
  const checkoutId = view?.kind === 'checkout' ? view.id : null;

  // Opening the checkout makes (or finds again) the pending payment. Nothing is unlocked by this.
  useEffect(() => {
    setPayment(null);
    setMethods([]);
    setMethod(null);
    setOutcome('approve');
    setStep('choose');
    setFailed(null);
    if (checkoutId === null) return;
    let alive = true;
    api
      .startDemoPayment(checkoutId, learnerId)
      .then((r) => {
        if (!alive) return;
        setPayment(r.payment);
        setMethods(r.methods);
      })
      .catch((e) => alive && setFailed(words(e)));
    return () => {
      alive = false;
    };
  }, [checkoutId, learnerId, attempt]);

  useEffect(() => {
    if (kind !== 'history') return;
    setHistory(null);
    setFailed(null);
    let alive = true;
    api
      .paymentHistory()
      .then((r) => alive && setHistory(r.payments))
      .catch((e) => alive && setFailed(words(e)));
    return () => {
      alive = false;
    };
  }, [kind]);

  async function answer(result: api.DemoOutcome) {
    if (!payment || working) return;
    setWorking(true);
    setFailed(null);
    try {
      const done = await api.answerDemoPayment(payment.reference, method ?? methods[0]?.key ?? 'card', result);
      setPayment(done.payment);
      setStep('result');
      onPaid();
    } catch (e) {
      setFailed(words(e));
    } finally {
      setWorking(false);
    }
  }

  if (!view) return null;
  const close = () => setView(null);

  // ------------------------------------------------------------------ payment history
  if (view.kind === 'history') {
    return (
      <Sheet visible title={t('Payment history')} sub={t('Demo payments use pretend money')} onClose={close} footer={<Btn label={t('Close')} tone="ghost" onPress={close} />}>
        {failed ? <Notice text={failed} /> : null}
        {!history && !failed ? <Busy text={t('Getting your payments')} /> : null}
        {history && history.length === 0 ? <P>{`${t('No payments yet')}. ${t('When you pay for a paid activity, each attempt is listed here.')}`}</P> : null}
        {(history ?? []).map((p) => (
          <View key={p.reference} style={st.row}>
            <Text maxFontSizeMultiplier={1.25} style={st.rowTitle}>
              {p.activity}
            </Text>
            <Small>{[t('for :name', { name: p.child }), p.method, `${p.amount} (${t(p.word)})`].filter(Boolean).join(' · ')}</Small>
            <Small>{[p.reference, p.date].filter(Boolean).join(' · ')}</Small>
            <View style={{ alignSelf: 'flex-start' }}>
              <TonePill text={t(p.statusLabel)} tone={STATUS_TONE[p.status] ?? 'grey'} />
            </View>
          </View>
        ))}
      </Sheet>
    );
  }

  if (!listing) return null;

  // ------------------------------------------------------------------ the demo checkout
  if (view.kind === 'checkout') {
    const chosen = methods.find((m) => m.key === method)?.name ?? '';
    let footer: ReactNode = <Btn label={t('Close')} tone="ghost" onPress={close} />;
    if (payment && step === 'choose') {
      footer = (
        <View style={{ gap: space[8] }}>
          {/* Kept above the buttons so a short phone never hides it. */}
          <Label>{t('Demo only: what should happen?')}</Label>
          <Segmented options={OUTCOMES.map((o) => ({ key: o.key, label: t(o.label) }))} value={outcome} onChange={setOutcome} />
          <Btn label={t('Continue')} tone="blue" disabled={!method || working} onPress={() => setStep('pay')} />
          <Btn label={t('Cancel and go back')} tone="ghost" loading={working} onPress={() => answer('cancel')} />
        </View>
      );
    } else if (payment && step === 'pay') {
      footer = (
        <View style={{ gap: space[8] }}>
          <Btn label={t('Pay :amount (pretend)', { amount: payment.amount })} loading={working} onPress={() => answer(outcome)} />
          <Btn label={t('Choose another way')} tone="ghost" disabled={working} onPress={() => setStep('choose')} />
        </View>
      );
    } else if (payment && step === 'result') {
      footer = (
        <View style={{ gap: space[8] }}>
          {payment.status === 'paid' ? <Btn label={t('See the activity')} onPress={() => setView({ kind: 'detail', id: listing.id })} /> : <Btn label={t('Try again')} onPress={() => setAttempt((n) => n + 1)} />}
          <Btn label={t('Done')} tone="ghost" onPress={close} />
        </View>
      );
    }

    return (
      <Sheet visible title={t('Demo checkout')} sub={t('Pretend money only')} onClose={close} footer={footer}>
        <Notice tone="info" text={t('Demo mode. Pretend money only. Nothing real is charged.')} />
        {failed ? <Notice text={failed} /> : null}
        {!payment && !failed ? <Busy text={t('Getting the checkout ready')} /> : null}

        {payment && step !== 'result' ? (
          <View style={st.amountBox}>
            <Text maxFontSizeMultiplier={1.2} style={st.amount}>
              {payment.amount}
            </Text>
            <Small style={{ textAlign: 'center' }}>{`${payment.activity} · ${t('for :name', { name: payment.child })}`}</Small>
            <Small style={{ textAlign: 'center' }}>{`${t('Reference')} ${payment.reference}`}</Small>
          </View>
        ) : null}

        {payment && step === 'choose' ? (
          <>
            <Label>{t('How do you want to pay?')}</Label>
            <View accessibilityRole="radiogroup" style={{ gap: space[8] }}>
              {methods.map((m) => {
                const on = m.key === method;
                return (
                  <Pressable key={m.key} accessibilityRole="radio" accessibilityState={{ selected: on }} onPress={() => setMethod(m.key)} style={[st.option, on && st.optionOn]}>
                    <Text maxFontSizeMultiplier={1.25} style={st.optionTitle}>
                      {m.name}
                    </Text>
                    <Small>{m.key === 'card' ? t('A pretend card. Nothing to type.') : t('A pretend wallet approval.')}</Small>
                  </Pressable>
                );
              })}
            </View>
          </>
        ) : null}

        {payment && step === 'pay' ? (
          <>
            <View style={st.row}>
              <Label>{chosen}</Label>
              <Small>{method === 'card' ? t('Pretend card number (read only)') : t('Pretend :method number (read only)', { method: chosen })}</Small>
              <Text maxFontSizeMultiplier={1.2} style={st.digits}>
                {method === 'card' ? '•••• •••• •••• 4242' : '0917 ••• 0000'}
              </Text>
            </View>
            <Small>{`${t('Demo ending:')} ${t(OUTCOMES.find((o) => o.key === outcome)?.label ?? '')}. ${t('You chose it on the previous step.')}`}</Small>
          </>
        ) : null}

        {payment && step === 'result' ? (
          <>
            <View style={st.result}>
              <Icon name={payment.status === 'paid' ? 'check-circle' : 'warning-circle'} size={s(64)} color={payment.status === 'paid' ? colors.ok : payment.declined ? colors.bad : colors.slate} />
              <Text maxFontSizeMultiplier={1.2} style={st.resultTitle}>
                {payment.status === 'paid' ? t('Unlocked for :name', { name: payment.child }) : payment.declined ? t('The payment was declined') : payment.status === 'cancelled' ? t('You cancelled') : payment.status === 'expired' ? t('The payment ran out of time') : t('The payment did not go through')}
              </Text>
              <P style={{ textAlign: 'center' }}>{payment.status === 'paid' ? t(':title is ready to read. No real money was charged.', { title: payment.activity }) : t('Nothing was unlocked and nothing was charged.')}</P>
            </View>
            <Record payment={payment} />
          </>
        ) : null}
      </Sheet>
    );
  }

  // ------------------------------------------------------------------ one activity
  const locked = !listing.unlocked;
  let footer: ReactNode = <Btn label={t('Close')} tone="ghost" onPress={close} />;
  if (locked && !listing.paid) footer = <Btn label={t('Get for free')} loading={busy} onPress={() => onUnlock(listing)} />;
  else if (locked && mode === 'demo') footer = <Btn label={t('Go to demo checkout')} icon="lock-simple" tone="blue" onPress={() => setView({ kind: 'checkout', id: listing.id })} />;
  else if (locked && mode === 'off') footer = <Btn label={t('Confirm unlock')} tone="blue" loading={busy} onPress={() => onUnlock(listing)} />;

  return (
    <Sheet visible title={listing.title} sub={[listing.grade ? t(listing.grade) : null, (listing.type ?? listing.skill) ? t((listing.type ?? listing.skill) as string) : null, listing.words ? t(':count words', { count: listing.words }) : null].filter(Boolean).join(' · ')} onClose={close} footer={footer}>
      <View style={st.tags}>
        {listing.level ? <TonePill text={t(listing.level)} tone={listing.level === 'Easy' ? 'green' : listing.level === 'Medium' ? 'amber' : 'red'} /> : null}
        {listing.unlocked ? <TonePill text={t('Unlocked')} tone="green" /> : <TonePill text={t(listing.price)} tone={listing.paid ? 'amber' : 'green'} />}
        {listing.matchesLevel ? <TonePill text={t('Right level for :name', { name: first })} tone="blue" /> : null}
        {listing.matchesPattern ? <TonePill text={t('Practises :skill', { skill: patternWords(listing.matchesPattern) })} tone="blue" /> : null}
      </View>
      {listing.teacher ? <Small>{t('Shared by :teacher', { teacher: listing.teacher })}</Small> : null}
      {listing.stars !== null ? <Small>{t(listing.ratings === 1 ? 'Rated :stars of 5 by 1 parent' : 'Rated :stars of 5 by :count parents', { stars: listing.stars, count: listing.ratings })}</Small> : null}
      {problem ? <Notice text={problem} /> : null}

      {listing.unlocked ? (
        <>
          {listing.passage ? (
            <>
              <Label>{t('What :name will read', { name: first })}</Label>
              <View style={st.passageBox}>
                <Text maxFontSizeMultiplier={1.25} style={st.passage}>
                  {listing.passage}
                </Text>
              </View>
            </>
          ) : null}
          <Small>{t(':name opens it from their own app, under extra practice.', { name: first })}</Small>
          <Label>{t('Your rating')}</Label>
          <View style={st.stars} accessibilityRole="radiogroup" accessibilityLabel={t('Your rating')}>
            {[1, 2, 3, 4, 5].map((n) => (
              <Pressable key={n} accessibilityRole="radio" accessibilityState={{ selected: listing.mine?.rating === n }} accessibilityLabel={t(n === 1 ? '1 star' : ':count stars', { count: n })} disabled={busy} onPress={() => onRate(listing, n)} style={st.star}>
                <Icon name="star" size={s(30)} color={(listing.mine?.rating ?? 0) >= n ? colors.goldDeep : colors.line} />
              </Pressable>
            ))}
          </View>
          {listing.receipt ? (
            <>
              <Label>{t('Receipt')}</Label>
              <Record payment={listing.receipt} />
              <Btn label={t('Payment history')} tone="ghost" compact onPress={() => setView({ kind: 'history' })} />
            </>
          ) : null}
        </>
      ) : (
        <>
          <P>{t('The words to read show here once it is unlocked for :name.', { name: first })}</P>
          <View style={st.amountBox}>
            <Text maxFontSizeMultiplier={1.2} style={st.amount}>
              {listing.price}
            </Text>
          </View>
          {listing.paid && mode === 'demo' ? <Small>{t("You go to TaraBasa's demo checkout, inside the app. We never ask for a card or wallet number, nothing is sent to any other company, and no real money is charged.")}</Small> : null}
          {listing.paid && mode === 'off' ? <Small>{t('This is a simulated payment, so nothing is charged.')}</Small> : null}
          {listing.paid && mode === 'paymongo' ? <Small>{t('Paid activities are unlocked on the website, with a test payment.')}</Small> : null}
        </>
      )}
    </Sheet>
  );
}

function Label({ children }: { children: ReactNode }) {
  return (
    <Text maxFontSizeMultiplier={1.25} style={st.label}>
      {children}
    </Text>
  );
}

/** The same six facts the website's receipt shows. */
function Record({ payment }: { payment: api.DemoPayment }) {
  const rows: [string, string | null][] = [
    [t('Status'), t(payment.statusLabel)],
    [t('Activity'), payment.activity],
    [t('For'), payment.child],
    [t('Paid with'), payment.method ?? t('Not chosen yet')],
    [t('Amount'), `${payment.amount} (${t(payment.word)})`],
    [t('Reference'), payment.reference],
    [t('Date'), payment.date],
  ];
  return (
    <View style={st.row}>
      {rows.map(([name, value]) =>
        value ? (
          <View key={name} style={st.pair}>
            <Small style={st.pairName}>{name}</Small>
            <Text maxFontSizeMultiplier={1.25} style={st.pairValue}>
              {value}
            </Text>
          </View>
        ) : null,
      )}
    </View>
  );
}

const st = StyleSheet.create({
  label: { fontFamily: fonts.uiBold, fontSize: s(13), letterSpacing: s(0.8), textTransform: 'uppercase', color: colors.slate },
  tags: { flexDirection: 'row', flexWrap: 'wrap', gap: space[6] },
  row: { backgroundColor: colors.white, borderRadius: s(16), borderWidth: 2, borderColor: colors.line, padding: space[12], gap: space[4] },
  rowTitle: { fontFamily: fonts.uiBold, fontSize: s(17), lineHeight: s(22), color: colors.ink },
  amountBox: { alignItems: 'center', gap: space[4], backgroundColor: colors.sky, borderRadius: s(16), padding: space[14] },
  amount: { fontFamily: fonts.display, fontSize: s(34), lineHeight: s(42), color: colors.ink },
  option: { minHeight: size.button, justifyContent: 'center', backgroundColor: colors.white, borderRadius: s(16), borderWidth: 2, borderColor: colors.line, paddingHorizontal: space[14], paddingVertical: space[8] },
  optionOn: { borderColor: colors.blue, backgroundColor: colors.sky },
  optionTitle: { fontFamily: fonts.uiBold, fontSize: s(18), color: colors.ink },
  digits: { fontFamily: fonts.uiBold, fontSize: s(22), letterSpacing: s(1.5), color: colors.ink },
  result: { alignItems: 'center', gap: space[8], paddingVertical: space[12] },
  resultTitle: { fontFamily: fonts.display, fontSize: s(24), lineHeight: s(30), color: colors.orange, textAlign: 'center' },
  passageBox: { backgroundColor: colors.sky, borderRadius: s(16), padding: space[14] },
  passage: { fontFamily: fonts.read, fontSize: s(19), lineHeight: s(30), color: colors.ink },
  stars: { flexDirection: 'row', gap: space[2] },
  star: { width: size.touch, height: size.touch, alignItems: 'center', justifyContent: 'center' },
  pair: { flexDirection: 'row', gap: space[10], alignItems: 'baseline' },
  pairName: { width: s(76) },
  pairValue: { flex: 1, fontFamily: fonts.uiBold, fontSize: s(15), color: colors.ink },
});
