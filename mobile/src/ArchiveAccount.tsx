import { useState } from 'react';
import { View } from 'react-native';
import * as api from './api';
import { Loading, TopBar, useLoad } from './teacher/kit';
import { Btn, IconBtn, Notice, P, Panel, Screen } from './ui';
import { space } from './theme';
import { t } from './lang';

/**
 * A Teacher or Parent archives their own account: hidden, signed out everywhere and kept. Signing in again brings it back. The server
 * says in plain sentences what will happen (ArchiveService, the same code the website's Profile page calls). Erasing for good is done by
 * the administrator on a written request.
 */
export function ArchiveAccount({ onBack, onArchived }: { onBack: () => void; onArchived: (message: string) => void }) {
  const { data, error: loadError, reload } = useLoad(() => api.archiveInfo(), []);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit() {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      const result = await api.archiveAccount();
      onArchived(result.message);
    } catch (e) {
      setError(e instanceof Error ? e.message : t('Something went wrong. Please try again.'));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen
      withTabBar
      header={<IconBtn icon="caret-left" label={t('Back')} onPress={onBack} />}
      footer={data ? <Btn label={t('Archive my account')} icon="archive" onPress={submit} loading={busy} /> : undefined}
    >
      <View style={{ gap: space[12], paddingVertical: space[8] }}>
        <TopBar title={t('Archive my account')} />
        {!data ? (
          <Loading error={loadError} onRetry={reload} text="Checking" />
        ) : (
          <>
            <Panel style={{ gap: space[10] }}>
              {data.lines.map((line, i) => (
                <P key={i}>{line}</P>
              ))}
            </Panel>
            {error ? <Notice text={error} /> : null}
          </>
        )}
      </View>
    </Screen>
  );
}
