import { useCallback, useEffect, useState } from 'react';
import { BackHandler, StyleSheet, View } from 'react-native';
import * as api from './api';
import type { Account, ClassCard, ClassList, ParentChild } from './api';
import { ArchiveAccount } from './ArchiveAccount';
import { MyProfile } from './MyProfile';
import { AddChild } from './parent/AddChild';
import { ChildCard, Children, LinkChild } from './parent/Children';
import { WhyStep } from './parent/WhyStep';
import { ChildWords } from './parent/ChildWords';
import { ArchiveChild } from './parent/ArchiveChild';
import { ResetPin } from './parent/ResetPin';
import { ParentActivities } from './parent/ParentActivities';
import { ParentAlerts } from './parent/ParentAlerts';
import { ParentHome } from './parent/ParentHome';
import { ParentProgress } from './parent/ParentProgress';
import { ScreenButton, ScreenSettingsSheet } from './parent/ScreenSettings';
import { setLanguage, t, TextScale } from './lang';
import { Activities } from './teacher/Activities';
import { ActivityScreen } from './teacher/ActivityScreen';
import { Alerts } from './teacher/Alerts';
import { Analytics } from './teacher/Analytics';
import { ClassScreen } from './teacher/ClassScreen';
import { Classes, ClassForm } from './teacher/Classes';
import { Generate } from './teacher/Generate';
import { LearnerScreen } from './teacher/LearnerScreen';
import { More } from './teacher/More';
import { Promotions } from './teacher/Promotions';
import { TeacherHome } from './teacher/TeacherHome';
import { TabBar, type TabItem } from './TabBar';
import { Btn, Busy } from './ui';
import { colors } from './theme';

type TeacherTab = 'home' | 'classes' | 'activities' | 'alerts' | 'more';
type ParentTab = 'home' | 'children' | 'progress' | 'activities' | 'alerts';

// The same places as the approved design: a Teacher's Analytics, Promotions and Profile live under More; a Parent's Profile
// opens from the picture at the top.
const TEACHER_TABS: TabItem<TeacherTab>[] = [
  { key: 'home', label: 'Home', icon: 'house' },
  { key: 'classes', label: 'Classes', icon: 'users' },
  { key: 'activities', label: 'Activities', icon: 'books' },
  { key: 'alerts', label: 'Alerts', icon: 'bell' },
  { key: 'more', label: 'More', icon: 'dots-three' },
];

const PARENT_TABS: TabItem<ParentTab>[] = [
  { key: 'home', label: 'Home', icon: 'house' },
  { key: 'children', label: 'Children', icon: 'student' },
  { key: 'progress', label: 'Progress', icon: 'chart-bar' },
  { key: 'activities', label: 'Activities', icon: 'books' },
  { key: 'alerts', label: 'Alerts', icon: 'bell' },
];

type Props = { account: Account; onSignOut: () => void; onArchived: (message: string) => void };

/**
 * The signed in app for a Teacher or a Parent: the bottom bar of the approved design, opened from the type of account (there
 * is no role picker to get wrong). The screens behind most tabs are still being built, and they say so. Log out and the
 * account's own details already work.
 */
export function AccountApp({ account, onSignOut, onArchived }: Props) {
  return account.role === 'teacher' ? <TeacherApp account={account} onSignOut={onSignOut} onArchived={onArchived} /> : <ParentApp account={account} onSignOut={onSignOut} onArchived={onArchived} />;
}

type ClassesRoute =
  | { name: 'list' }
  | { name: 'class'; id: number }
  | { name: 'learner'; classId: number; id: number }
  | { name: 'new' }
  | { name: 'edit'; card: ClassCard };

type ActivitiesRoute = { name: 'list' } | { name: 'activity'; id: number } | { name: 'generate' };

type MoreRoute = 'menu' | 'analytics' | 'promotions' | 'profile' | 'archive';

function TeacherApp({ account: initial, onSignOut, onArchived }: Props) {
  const [account, setAccount] = useState(initial);
  const [tab, setTab] = useState<TeacherTab>('home');
  const [route, setRoute] = useState<ClassesRoute>({ name: 'list' });
  const [actRoute, setActRoute] = useState<ActivitiesRoute>({ name: 'list' });
  const [moreRoute, setMoreRoute] = useState<MoreRoute>('menu');
  // The grades this teacher handles and the current school year come from the Classes list, so a new class is made with the server's own idea of "this year".
  const [meta, setMeta] = useState<{ grades: string[]; currentSchoolYear: string; years: { label: string; name: string }[]; canTypeDates: boolean } | null>(null);
  // Bumped when a class (or an activity) changes, so the list and the page behind fetch again when they come back into view.
  const [refresh, setRefresh] = useState(0);
  const [actRefresh, setActRefresh] = useState(0);
  const [alertCount, setAlertCount] = useState(0);
  const [claimable, setClaimable] = useState(0);
  // The school year shown on Classes (null is this year) and what the last class action said (a learner moved, for example).
  const [classYear, setClassYear] = useState<string | null>(null);
  const [classFlash, setClassFlash] = useState<string | null>(null);
  const active = account.teacher?.status === 'Active';

  const goTab = (next: TeacherTab) => {
    setTab(next);
    if (next !== 'classes') {
      setRoute({ name: 'list' });
      setClassFlash(null);
    }
    if (next !== 'activities') setActRoute({ name: 'list' });
    if (next !== 'more') setMoreRoute('menu');
  };

  // The phone's back button: one step back inside a tab, then to Home, then out of the app.
  const back = useCallback(() => {
    if (tab === 'classes' && route.name !== 'list') {
      setRoute(route.name === 'learner' ? { name: 'class', id: route.classId } : route.name === 'edit' ? { name: 'class', id: route.card.id } : { name: 'list' });
      return true;
    }
    if (tab === 'activities' && actRoute.name !== 'list') {
      setActRoute({ name: 'list' });
      return true;
    }
    if (tab === 'more' && moreRoute !== 'menu') {
      setMoreRoute(moreRoute === 'archive' ? 'profile' : 'menu');
      return true;
    }
    if (tab !== 'home') {
      goTab('home');
      return true;
    }
    return false;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tab, route, actRoute, moreRoute]);
  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', back);
    return () => sub.remove();
  }, [back]);

  let screen;
  if (tab === 'home') {
    screen = (
      <TeacherHome
        account={account}
        go={goTab}
        onLoaded={(h) => {
          setAlertCount(h.counts.alerts + (h.counts.news ?? 0));
          setClaimable(h.counts.claim);
        }}
      />
    );
  } else if (tab === 'more') {
    if (moreRoute === 'analytics') screen = <Analytics onBack={() => setMoreRoute('menu')} />;
    else if (moreRoute === 'promotions') screen = <Promotions active={active} onBack={() => setMoreRoute('menu')} />;
    else if (moreRoute === 'profile') screen = <MyProfile account={account} onBack={() => setMoreRoute('menu')} onAccount={setAccount} onArchive={() => setMoreRoute('archive')} />;
    else if (moreRoute === 'archive') screen = <ArchiveAccount onBack={() => setMoreRoute('profile')} onArchived={onArchived} />;
    else screen = <More account={account} claimable={claimable} onOpen={setMoreRoute} onSignOut={onSignOut} />;
  } else if (tab === 'alerts') {
    screen = (
      <Alerts
        active={active}
        refreshKey={actRefresh}
        onCount={setAlertCount}
        onLearner={(classId, id) => {
          setTab('classes');
          setRoute({ name: 'learner', classId, id });
        }}
      />
    );
  } else if (tab === 'activities') {
    // The list stays mounted (hidden) behind an activity, so the filter and search are still there when you come back.
    screen = (
      <>
        <View style={{ flex: 1, display: actRoute.name === 'list' ? 'flex' : 'none' }}>
          <Activities active={active} refreshKey={actRefresh} onOpen={(id) => setActRoute({ name: 'activity', id })} onGenerate={() => setActRoute({ name: 'generate' })} />
        </View>
        {actRoute.name === 'activity' ? (
          <ActivityScreen key={actRoute.id} id={actRoute.id} locked={!active} onBack={() => setActRoute({ name: 'list' })} onChanged={() => setActRefresh((n) => n + 1)} />
        ) : null}
        {actRoute.name === 'generate' ? (
          <Generate
            onBack={() => setActRoute({ name: 'list' })}
            onStarted={() => {
              setActRefresh((n) => n + 1);
              setActRoute({ name: 'list' });
            }}
          />
        ) : null}
      </>
    );
  } else if (tab === 'classes') {
    if (route.name === 'class') {
      screen = (
        <ClassScreen
          id={route.id}
          refreshKey={refresh}
          flash={classFlash}
          onBack={() => {
            setClassFlash(null);
            setRoute({ name: 'list' });
          }}
          onLearner={(id) => {
            setClassFlash(null);
            setRoute({ name: 'learner', classId: route.id, id });
          }}
          onEdit={(card) => setRoute({ name: 'edit', card })}
          onArchived={(message) => {
            // The class is archived: back to the list, which says what happened and fetches again.
            setClassFlash(message);
            setRefresh((n) => n + 1);
            setRoute({ name: 'list' });
          }}
        />
      );
    } else if (route.name === 'learner') {
      // A child moved to another class or taken out of this one is not in this class any more: back to the class, which says what happened.
      const leftThisClass = (message: string) => {
        setClassFlash(message);
        setRefresh((n) => n + 1);
        setRoute({ name: 'class', id: route.classId });
      };
      screen = <LearnerScreen classId={route.classId} id={route.id} onBack={() => setRoute({ name: 'class', id: route.classId })} onMoved={leftThisClass} onRemoved={leftThisClass} />;
    } else if ((route.name === 'new' || route.name === 'edit') && meta) {
      screen = (
        <ClassForm
          mode={route.name}
          card={route.name === 'edit' ? route.card : null}
          grades={meta.grades}
          schoolYear={route.name === 'edit' ? route.card.schoolYear : meta.currentSchoolYear}
          years={meta.years}
          canTypeDates={meta.canTypeDates}
          onBack={() => setRoute(route.name === 'edit' ? { name: 'class', id: route.card.id } : { name: 'list' })}
          onSaved={(card) => {
            setRefresh((n) => n + 1);
            setRoute({ name: 'class', id: card.id });
          }}
        />
      );
    } else {
      screen = (
        <Classes
          year={classYear}
          onYear={setClassYear}
          active={active}
          refreshKey={refresh}
          flash={classFlash}
          onOpen={(id) => {
            setClassFlash(null);
            setRoute({ name: 'class', id });
          }}
          onNew={() => {
            setClassFlash(null);
            setRoute({ name: 'new' });
          }}
          onLoaded={(list) =>
            setMeta({
              grades: list.grades,
              currentSchoolYear: list.currentSchoolYear,
              // The years that still take a new class, as the server says. An older server sends no yearInfo: then only the current year is offered, by its label alone.
              years: list.yearInfo ? Object.values(list.yearInfo).filter((y) => y.can.manage).map((y) => ({ label: y.label, name: y.name })) : [],
              canTypeDates: !!list.yearInfo,
            })
          }
        />
      );
    }
  } else {
    screen = null;
  }

  const tabs = TEACHER_TABS.map((item) => (item.key === 'alerts' && alertCount > 0 ? { ...item, badge: alertCount } : item));

  return (
    <View style={st.root}>
      <View style={{ flex: 1 }}>{screen}</View>
      <TabBar tabs={tabs} active={tab} onChange={goTab} />
    </View>
  );
}

type ChildrenRoute = { name: 'list' } | { name: 'add' } | { name: 'link' } | { name: 'card'; child: ParentChild } | { name: 'why'; child: ParentChild } | { name: 'words'; child: ParentChild } | { name: 'pin'; child: ParentChild } | { name: 'remove'; child: ParentChild };

function ParentApp({ account: initial, onSignOut, onArchived }: Props) {
  const [account, setAccount] = useState(initial);
  const [tab, setTab] = useState<ParentTab>('home');
  const [route, setRoute] = useState<ChildrenRoute>({ name: 'list' });
  const [profile, setProfile] = useState(false);
  // Deleting the whole account is a step beyond the profile.
  const [deleting, setDeleting] = useState(false);
  // The child being looked at stays the same when you move between Home, Progress and Activities. Null lets the server pick the first.
  const [childId, setChildId] = useState<number | null>(null);
  // Bumped when children, unlocks or alerts change, so the screens behind fetch again when they come back into view.
  const [refresh, setRefresh] = useState(0);
  const [unread, setUnread] = useState(0);
  const [flash, setFlash] = useState<string | null>(null);
  // The parent's language and text size (the same choice as on the website). Undefined while it is being fetched, null when it
  // could not be (the screens then stay in English at the normal size).
  const [prefs, setPrefs] = useState<api.ParentPreferences | null | undefined>(undefined);
  const [choosing, setChoosing] = useState(false);
  useEffect(() => {
    let alive = true;
    api
      .parentPreferences()
      .then((p) => alive && setPrefs(p))
      .catch(() => alive && setPrefs(null));
    return () => {
      alive = false;
      setLanguage('en'); // signing out leaves the sign in screens in English
    };
  }, []);
  const language = prefs?.language ?? 'en';
  setLanguage(language); // before any screen below is drawn
  const scale = prefs?.textSizes.find((x) => x.key === prefs.textSize)?.scale ?? 1;

  const goTab = (next: ParentTab) => {
    setProfile(false);
    setTab(next);
    if (next !== 'children') setRoute({ name: 'list' });
    setFlash(null);
  };

  const addChild = () => {
    setProfile(false);
    setTab('children');
    setRoute({ name: 'add' });
  };

  // The phone's back button: one step back (a form, a card, the profile), then Home, then out of the app.
  const back = useCallback(() => {
    if (profile && deleting) {
      setDeleting(false);
      return true;
    }
    if (profile) {
      setProfile(false);
      return true;
    }
    if (tab === 'children' && (route.name === 'why' || route.name === 'words' || route.name === 'pin' || route.name === 'remove')) {
      setRoute({ name: 'card', child: route.child });
      return true;
    }
    if (tab === 'children' && route.name !== 'list') {
      setRoute({ name: 'list' });
      return true;
    }
    if (tab !== 'home') {
      goTab('home');
      return true;
    }
    return false;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [profile, deleting, tab, route]);
  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', back);
    return () => sub.remove();
  }, [back]);

  let screen;
  if (prefs === undefined) {
    screen = <Busy text="Getting ready" style={{ flex: 1, justifyContent: 'center' }} />;
  } else if (profile && deleting) {
    screen = <ArchiveAccount onBack={() => setDeleting(false)} onArchived={onArchived} />;
  } else if (profile) {
    screen = (
      <MyProfile
        account={account}
        onBack={() => setProfile(false)}
        onAccount={setAccount}
        onArchive={() => setDeleting(true)}
        onScreenSettings={prefs ? () => setChoosing(true) : undefined}
        extra={<Btn label={t('Log out')} tone="ghost" icon="sign-out" onPress={onSignOut} />}
      />
    );
  } else if (tab === 'home') {
    screen = (
      <ParentHome
        account={account}
        childId={childId}
        onPick={setChildId}
        refreshKey={refresh}
        onProfile={() => setProfile(true)}
        onAdd={addChild}
        go={goTab}
        onLoaded={(h) => setUnread(h.unread)}
        settings={prefs ? <ScreenButton language={prefs.language} onPress={() => setChoosing(true)} /> : null}
      />
    );
  } else if (tab === 'children') {
    if (route.name === 'add') {
      screen = (
        <AddChild
          onBack={() => setRoute({ name: 'list' })}
          onDone={() => {
            setRefresh((n) => n + 1);
            setRoute({ name: 'list' });
          }}
          onCard={(child) => {
            setRefresh((n) => n + 1);
            setRoute({ name: 'card', child });
          }}
        />
      );
    } else if (route.name === 'link') {
      screen = (
        <LinkChild
          onBack={() => setRoute({ name: 'list' })}
          onLinked={(message) => {
            setFlash(message);
            setRefresh((n) => n + 1);
            setRoute({ name: 'list' });
          }}
        />
      );
    } else if (route.name === 'card') {
      screen = (
        <ChildCard
          child={route.child}
          onBack={() => setRoute({ name: 'list' })}
          onProgress={() => {
            setChildId(route.child.id);
            goTab('progress');
          }}
          onWhy={() => setRoute({ name: 'why', child: route.child })}
          onWords={() => setRoute({ name: 'words', child: route.child })}
          onNewPin={() => setRoute({ name: 'pin', child: route.child })}
          onArchive={() => setRoute({ name: 'remove', child: route.child })}
        />
      );
    } else if (route.name === 'why') {
      screen = <WhyStep child={route.child} onBack={() => setRoute({ name: 'card', child: route.child })} />;
    } else if (route.name === 'words') {
      screen = <ChildWords child={route.child} onBack={() => setRoute({ name: 'card', child: route.child })} />;
    } else if (route.name === 'remove') {
      screen = (
        <ArchiveChild
          child={route.child}
          onBack={() => setRoute({ name: 'card', child: route.child })}
          onDone={(message) => {
            setFlash(message);
            setChildId(null);
            setRefresh((n) => n + 1);
            setRoute({ name: 'list' });
          }}
        />
      );
    } else if (route.name === 'pin') {
      screen = <ResetPin child={route.child} onBack={() => setRoute({ name: 'card', child: route.child })} onDone={() => setRoute({ name: 'card', child: route.child })} />;
    } else {
      screen = (
        <Children
          refreshKey={refresh}
          flash={flash}
          onOpen={(child) => setRoute({ name: 'card', child })}
          onAdd={() => setRoute({ name: 'add' })}
          onLink={() => setRoute({ name: 'link' })}
          onRestored={(message) => {
            setFlash(message);
            setRefresh((n) => n + 1);
          }}
        />
      );
    }
  } else if (tab === 'progress') {
    screen = <ParentProgress account={account} childId={childId} onPick={setChildId} refreshKey={refresh} onProfile={() => setProfile(true)} go={goTab} />;
  } else if (tab === 'activities') {
    screen = <ParentActivities childId={childId} onPick={setChildId} refreshKey={refresh} onAdd={addChild} />;
  } else {
    screen = <ParentAlerts refreshKey={refresh} onUnread={setUnread} />;
  }

  const tabs = PARENT_TABS.map((item) => ({ ...item, label: t(item.label), badge: item.key === 'alerts' && unread > 0 ? unread : undefined }));

  return (
    <TextScale scale={scale}>
      <View style={st.root}>
        {/* A new language starts the screen afresh, so the sentences from the server arrive in it too. */}
        <View key={language} style={{ flex: 1 }}>
          {screen}
        </View>
        <TabBar tabs={tabs} active={tab} onChange={goTab} />
        {prefs ? <ScreenSettingsSheet visible={choosing} prefs={prefs} onClose={() => setChoosing(false)} onSave={async (change) => setPrefs(await api.saveParentPreferences(change))} /> : null}
      </View>
    </TextScale>
  );
}

const st = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.page },
});
