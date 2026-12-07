import { useEffect, useState, type ReactNode } from 'react';
import { KeyboardAvoidingView, Modal, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import * as api from '../api';
import { Btn, H1, IconBtn, Notice, P, Small } from '../ui';
import { colors, size, space } from '../theme';
import { s } from '../scale';
import { t } from '../lang';

/**
 * The two ways a Teacher lets go of a child or a class, each behind a sheet that says in plain words what changes and what does not.
 * NEITHER deletes a child: the account, the readings and the level stay with the family, and the parents are told. A class is archived,
 * never deleted. Every rule is on the server (TeacherClassService::removeLearner and ::archive, shared with the website); these sheets
 * only explain it and show what the server says. The same words as the website's windows.
 */

/** A full screen sheet: a close button and title at the top, the words in the middle, the buttons at the bottom where the thumb is. */
export function Sheet({ visible, title, sub, onClose, children, footer }: { visible: boolean; title: string; sub?: string; onClose: () => void; children: ReactNode; footer: ReactNode }) {
  const insets = useSafeAreaInsets();

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding">
        <View style={[st.root, { paddingTop: insets.top + 8, paddingBottom: Math.max(insets.bottom, 12) }]}>
          <View style={st.top}>
            <IconBtn icon="x" label={t('Close')} onPress={onClose} />
            <View style={{ flex: 1 }}>
              <H1>{title}</H1>
              {sub ? <Small>{sub}</Small> : null}
            </View>
          </View>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={st.body}>
            {children}
          </ScrollView>
          <View style={st.foot}>{footer}</View>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

function Bullet({ children }: { children: ReactNode }) {
  return (
    <View style={st.bullet}>
      <View style={st.dot} />
      <P style={{ flex: 1 }}>{children}</P>
    </View>
  );
}

// ------------------------------------------------------------------ take a learner out of the class

type RemoveProps = {
  visible: boolean;
  classId: number;
  className: string;
  learner: api.RosterLearner;
  onClose: () => void;
  /** The child is out: the app goes back to the class, which no longer lists them, and shows the sentence the server gave. */
  onRemoved: (message: string) => void;
};

export function RemoveLearnerSheet({ visible, classId, className, learner, onClose, onRemoved }: RemoveProps) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const first = learner.firstName;

  useEffect(() => {
    if (visible) {
      setBusy(false);
      setError(null);
    }
  }, [visible]);

  async function remove() {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      const done = await api.removeLearnerFromClass(classId, learner.id);
      onRemoved(done.message);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet
      visible={visible}
      title={`Take ${first} out of ${className}?`}
      sub={[learner.code, learner.grade].filter(Boolean).join(' · ')}
      onClose={onClose}
      footer={
        <>
          {error ? <Notice text={error} /> : null}
          <Btn label="Take out of class" tone="danger" icon="user-minus" onPress={remove} loading={busy} accessibilityHint={`${first} is not deleted. Only the link to ${className} ends.`} />
          <Btn label="Cancel" tone="ghost" onPress={onClose} />
        </>
      }
    >
      <Bullet>{first} is not deleted. The account, readings and reading level stay with the family.</Bullet>
      <Bullet>
        What was given to {className} or to its reading groups stops reaching {first}. What you gave {first} directly stays on {first}'s own list.
      </Bullet>
      <Bullet>{first}'s parents are told.</Bullet>
      <Bullet>
        To add {first} again, use the Learner Code {learner.code}, in this class or another {learner.grade ?? ''} class.
      </Bullet>
    </Sheet>
  );
}

// ------------------------------------------------------------------ archive the class

type ArchiveProps = {
  visible: boolean;
  card: api.ClassCard;
  /** What archiving would change, counted by the server. */
  impact: { learners: number };
  onClose: () => void;
  /** The class is archived: the app goes back to the class list and shows the sentence the server gave. */
  onArchived: (message: string) => void;
};

export function ArchiveClassSheet({ visible, card, impact, onClose, onArchived }: ArchiveProps) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const n = impact.learners;

  useEffect(() => {
    if (visible) {
      setBusy(false);
      setError(null);
    }
  }, [visible]);

  async function archive() {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      const done = await api.archiveClass(card.id);
      onArchived(done.message);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet
      visible={visible}
      title="Archive this class?"
      sub={`${card.name} · ${card.grade}`}
      onClose={onClose}
      footer={
        <>
          {error ? <Notice text={error} /> : null}
          <Btn label="Archive class" icon="archive" onPress={archive} loading={busy} />
          <Btn label="Cancel" tone="ghost" onPress={onClose} />
        </>
      }
    >
      {n > 0 ? <Bullet>{`${n} ${n === 1 ? 'learner leaves' : 'learners leave'} the class. Nobody is deleted, and their parents are told.`}</Bullet> : null}
      <Bullet>The class moves to Archived. Readings, activities and history are kept.</Bullet>
      <Bullet>Restore brings the class back. Add the learners again with their codes.</Bullet>
    </Sheet>
  );
}

const st = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.white },
  top: { flexDirection: 'row', alignItems: 'center', gap: space[12], paddingHorizontal: size.gutter, paddingBottom: space[8] },
  body: { padding: size.gutter, gap: space[12], paddingBottom: space[24] },
  foot: { paddingHorizontal: size.gutter, paddingTop: space[8], gap: space[8] },
  bullet: { flexDirection: 'row', gap: space[8], alignItems: 'flex-start' },
  dot: { width: s(8), height: s(8), borderRadius: s(4), backgroundColor: colors.orange, marginTop: s(8) },
});
