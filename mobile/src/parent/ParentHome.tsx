import { useEffect, type ReactNode } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import * as api from '../api';
import { AccountAvatar } from '../AccountAvatar';
import { Avatar, Btn, H2, Icon, P, Panel, Screen, Small } from '../ui';
import { Banner, ListRow, Loading, TonePill, Tile, useLoad } from '../teacher/kit';
import { Card, ChildChips, ChildFace, LevelPill, Meter } from './kit';
import { colors, fonts, size, space } from '../theme';
import { s } from '../scale';
import { t, Text } from '../lang';

type Props = {
  account: api.Account;
  childId: number | null;
  onPick: (id: number) => void;
  refreshKey: number;
  onProfile: () => void;
  onAdd: () => void;
  go: (to: 'children' | 'progress' | 'activities' | 'alerts') => void;
  /** Tells the app how many alerts are unread (for the badge on the bottom bar) and which child is showing. */
  onLoaded: (home: api.ParentHome) => void;
  /** The language and text size button, beside the picture. */
  settings?: ReactNode;
};

/** "Good morning" and so on, in the family's own time (the Philippines), whatever the phone's clock says. A phone whose engine lacks this just says "Hello". */
function greeting(): string {
  try {
    const hour = Number(new Intl.DateTimeFormat('en-US', { hour: 'numeric', hour12: false, timeZone: 'Asia/Manila' }).format(new Date())) % 24;
    if (Number.isNaN(hour)) return 'Hello';
    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
  } catch {
    return 'Hello';
  }
}

/**
 * Parent Home: one child at a time (pick from the chips). What matters first: a banner if the latest reading was flagged, then the
 * child's week (days in a row, points, words a minute), this week's goal, badges, who started the readings, and the recent ones.
 * Every number comes from the same sources the child's own Home uses, so the two screens never disagree.
 */
export function ParentHome({ account, childId, onPick, refreshKey, onProfile, onAdd, go, onLoaded, settings }: Props) {
  const { data, error, reload } = useLoad(() => api.parentHome(childId), [childId, refreshKey]);
  useEffect(() => {
    if (data) onLoaded(data);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data]);

  const c = data?.child ?? null;

  return (
    <Screen withTabBar>
      <View style={st.top}>
        <View style={{ flex: 1 }}>
          <Text maxFontSizeMultiplier={1.2} style={st.hi} numberOfLines={2}>
            {t('Hi, :name', { name: account.firstName })}
          </Text>
          <Small>{data && data.children.length > 0 ? `${t(greeting())}. ${t(data.children.length === 1 ? 'Here is how your child is doing.' : 'Here is how your children are doing.')}` : `${t(greeting())}. ${t('Welcome to TaraBasa AI')}`}</Small>
        </View>
        {/* The picture, with the language and text size button under it, so the greeting keeps its width. */}
        <View style={st.corner}>
          <Pressable accessibilityRole="button" accessibilityLabel={t('My profile')} onPress={onProfile} style={st.profile}>
            <AccountAvatar account={account} px={s(44)}>
              <Avatar name={account.firstName} px={s(44)} />
            </AccountAvatar>
          </Pressable>
          {settings}
        </View>
      </View>

      <View style={{ gap: space[14] }}>
        {!data ? (
          <Loading error={error} onRetry={reload} text="Getting your children" />
        ) : data.children.length === 0 ? (
          <View style={st.empty}>
            <Icon name="users-three" size={s(56)} color={colors.blue} />
            <H2 style={{ textAlign: 'center' }}>{t('No children added yet')}</H2>
            <P style={{ textAlign: 'center' }}>{t('Add your first child to follow their reading with TaraBasa AI.')}</P>
            <Btn label={t('Add your child')} icon="plus" onPress={onAdd} style={{ alignSelf: 'stretch' }} />
          </View>
        ) : (
          <>
            <ChildChips children={data.children} selected={data.selected} onPick={onPick} />

            {c?.flagged ? (
              <Banner
                tone="red"
                icon="warning-circle"
                title={t(':name needs attention', { name: c.firstName })}
                text={t('Their most recent reading was flagged for extra support. A quick look could help.')}
                action={<Btn label={t('See')} compact onPress={() => go('progress')} />}
              />
            ) : null}

            {c ? (
              <>
                <Card style={{ gap: space[12] }}>
                  <View style={st.who}>
                    <ChildFace child={c} px={s(64)} />
                    <View style={{ flex: 1, gap: space[4] }}>
                      <Text maxFontSizeMultiplier={1.2} style={st.name} numberOfLines={2}>
                        {c.firstName}
                      </Text>
                      <Small>{[t(c.grade ?? ''), c.className ?? t('Not in a class yet')].join(' · ')}</Small>
                      <LevelPill level={c.level} />
                    </View>
                  </View>
                  <View style={{ flexDirection: 'row', gap: space[10] }}>
                    <Tile value={c.summary.dayStreak} label={t('Days in a row')} />
                    <Tile value={c.points} label={t('Points')} />
                    <Tile value={c.wcpm ?? t('None')} label={t('Words a minute')} />
                  </View>
                </Card>

                <Panel style={{ gap: space[8] }}>
                  <H2>{t("This week's goal")}</H2>
                  <Meter value={c.summary.weeklyCount} max={c.summary.weeklyTarget} tone={c.summary.weeklyMet ? 'green' : 'blue'} />
                  <P style={{ color: colors.ink }}>
                    {c.summary.weeklyMet
                      ? t(c.summary.weeklyCount === 1 ? 'Goal reached! :name read 1 time this week.' : 'Goal reached! :name read :count times this week.', { name: c.firstName, count: c.summary.weeklyCount })
                      : t(':done of :target readings this week. :left to go.', { done: c.summary.weeklyCount, target: c.summary.weeklyTarget, left: c.summary.weeklyLeft })}
                  </P>
                </Panel>

                <Panel style={{ gap: space[8] }}>
                  <H2>{t('Badges')}</H2>
                  <P style={{ color: colors.ink }}>
                    {t(':earned of :total earned', { earned: c.summary.badgesEarned, total: c.summary.badgesTotal })}
                  </P>
                  {c.summary.latestBadges.length > 0 ? (
                    <View style={st.badges}>
                      {c.summary.latestBadges.map((b, i) => (
                        <View key={`${b.name}-${i}`} style={st.badge}>
                          <Icon name={b.icon} size={s(22)} color={colors.goldDeep} />
                          <Text maxFontSizeMultiplier={1.2} style={st.badgeText}>
                            {b.name}
                          </Text>
                        </View>
                      ))}
                    </View>
                  ) : (
                    <Small>{t('No badges yet. They are earned by reading.')}</Small>
                  )}
                </Panel>

                <View style={{ flexDirection: 'row', gap: space[10] }}>
                  <Source label={t('From your teacher')} s={c.sources.teacher} />
                  <Source label={t('Started by you')} s={c.sources.parent} />
                </View>

                <View style={st.head}>
                  <H2>{t('Recent readings')}</H2>
                  <Pressable accessibilityRole="button" accessibilityLabel={t('See all readings')} onPress={() => go('progress')} style={st.link}>
                    <Text maxFontSizeMultiplier={1.2} style={st.linkText}>
                      {t('See all')}
                    </Text>
                  </Pressable>
                </View>
                {c.recent.length === 0 ? (
                  <Small>{t('No readings yet for :name. Once they read something, it shows up here.', { name: c.firstName })}</Small>
                ) : (
                  c.recent.map((r) => <Reading key={r.id} r={r} />)
                )}

                <Btn label={t('Browse extra activities')} icon="books" onPress={() => go('activities')} />
              </>
            ) : null}

            <Btn label={t('Add another child')} tone="ghost" compact icon="plus" onPress={onAdd} />
          </>
        )}
      </View>
    </Screen>
  );
}

function Source({ label, s: x }: { label: string; s: { count: number; average: number | null } }) {
  return (
    <View style={st.source}>
      <Text maxFontSizeMultiplier={1.2} style={st.sourceValue}>
        {x.count}
      </Text>
      <Small style={{ textAlign: 'center' }}>{label}</Small>
      <Small style={{ textAlign: 'center' }}>{x.average !== null ? t('Average :percent%', { percent: x.average }) : t('No readings')}</Small>
    </View>
  );
}

/** One reading, as the parent sees it: the activity, the accuracy and who started it. Never a harsh word for a low score. */
export function Reading({ r }: { r: api.ParentSession }) {
  const accuracy = t(':percent% accuracy', { percent: r.accuracy ?? 0 });
  const sub = r.flagged ? t('Flagged for extra support') : r.movedText ? `${accuracy}, ${r.movedText}` : r.moved ? `${accuracy}, ${t('moved to :step', { step: r.moved })}` : r.accuracy !== null ? accuracy : t('No score');
  return (
    <ListRow
      lead={<Icon name={r.flagged ? 'warning-circle' : 'check-circle'} size={s(28)} color={r.flagged ? colors.bad : colors.ok} />}
      title={r.title}
      sub={`${sub} · ${t(r.day)}`}
      right={<TonePill text={r.source === 'Parent' ? t('You') : t('Teacher')} tone={r.source === 'Parent' ? 'blue' : 'grey'} />}
    />
  );
}

const st = StyleSheet.create({
  top: { flexDirection: 'row', alignItems: 'center', gap: space[12], marginBottom: space[12] },
  hi: { fontFamily: fonts.display, fontSize: s(26), lineHeight: s(36), color: colors.orange },
  profile: { width: size.button, height: size.button, alignItems: 'center', justifyContent: 'center' },
  corner: { alignItems: 'center', gap: space[2] },
  empty: { alignItems: 'center', gap: space[10], paddingVertical: space[24] },
  who: { flexDirection: 'row', alignItems: 'center', gap: space[12] },
  name: { fontFamily: fonts.display, fontSize: s(26), lineHeight: s(34), color: colors.ink },
  badges: { flexDirection: 'row', flexWrap: 'wrap', gap: space[6] },
  badge: { flexDirection: 'row', alignItems: 'center', gap: space[4], backgroundColor: colors.gold, borderRadius: s(20), paddingHorizontal: space[10], minHeight: s(34) },
  badgeText: { fontFamily: fonts.uiBold, fontSize: s(14), color: colors.warn },
  source: { flex: 1, minWidth: 0, backgroundColor: colors.sky, borderRadius: s(16), alignItems: 'center', justifyContent: 'center', padding: space[10], gap: space[2] },
  sourceValue: { fontFamily: fonts.display, fontSize: s(28), lineHeight: s(34), color: colors.blueDark },
  // The link drops under a long title (Larger text, a long Cebuano heading) instead of squeezing it into a column of three lines.
  head: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between' },
  link: { minHeight: s(48), minWidth: s(48), alignItems: 'center', justifyContent: 'center', paddingHorizontal: space[8] },
  linkText: { fontFamily: fonts.uiBold, fontSize: s(16), color: colors.blueDark, textDecorationLine: 'underline' },
});
