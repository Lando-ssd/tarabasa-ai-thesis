import { useState } from 'react';
import { View } from 'react-native';
import * as api from '../api';
import { Btn, IconBtn, Notice, P, Panel, Screen } from '../ui';
import { TopBar } from '../teacher/kit';
import { ChildFace } from './kit';
import { space } from '../theme';
import { s } from '../scale';
import { t } from '../lang';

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
      setError(e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen withTabBar header={<IconBtn icon="caret-left" label={t('Back')} onPress={onBack} />} footer={<Btn label={t('Archive :name', { name: first })} icon="archive" onPress={submit} loading={busy} />}>
      <View style={{ gap: space[10], paddingVertical: space[8] }}>
        <TopBar title={t('Archive :name?', { name: first })} right={<ChildFace child={child} px={s(52)} />} />
        <Panel style={{ gap: space[10] }}>
          <P>{t(':name cannot sign in while archived, and leaves the class.', { name: first })}</P>
          <P>{t('Readings, badges and words are kept.')}</P>
          <P>{t('Restore any time from Archived children.')}</P>
          <P>{t('To erase for good, ask the administrator in writing.')}</P>
        </Panel>
        {error ? <Notice text={error} /> : null}
      </View>
    </Screen>
  );
}
