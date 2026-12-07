import { useState } from 'react';
import { View } from 'react-native';
import * as api from '../api';
import { Btn, IconBtn, Notice, P, Panel, Screen } from '../ui';
import { TopBar } from '../teacher/kit';
import { ChildFace } from './kit';
import { space } from '../theme';
import { s } from '../scale';

/**
 * A guardian archives a child: hidden, signed out and kept, never deleted. Every real rule is on the server (ArchiveService); this
 * screen only says in plain words what changes.
 */
export function ArchiveChild({ child, onBack, onDone }: { child: api.ParentChild; onBack: () => void; onDone: (message: string) => void }) {
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const first = child.firstName;

  async function submit() {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      const result = await api.archiveChild(child.id);
      onDone(result.message);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen withTabBar header={<IconBtn icon="caret-left" label="Back" onPress={onBack} />} footer={<Btn label={`Archive ${first}`} icon="archive" onPress={submit} loading={busy} />}>
      <View style={{ gap: space[10], paddingVertical: space[8] }}>
        <TopBar title={`Archive ${first}?`} right={<ChildFace child={child} px={s(52)} />} />
        <Panel style={{ gap: space[10] }}>
          <P>{first} cannot sign in while archived, and leaves the class.</P>
          <P>Readings, badges and words are kept.</P>
          <P>Restore any time from Archived children.</P>
          <P>To erase for good, ask the administrator in writing.</P>
        </Panel>
        {error ? <Notice text={error} /> : null}
      </View>
    </Screen>
  );
}
