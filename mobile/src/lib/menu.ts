import { useEffect, useState } from 'react';
import { api, useFarm } from './farm';
import { read, write } from './storage';

export type MenuLink = { url: string; name: string; icon: string; about: string; ready: boolean };
export type Section = { name: string; icon: string; links: MenuLink[] };

/** The website's menu for this person: their role and package decide what is in it. Kept for when there is no signal. */
export function useMenu(panel: 'farm' | 'platform'): Section[] | null {
  const { farm } = useFarm();
  const id = panel === 'platform' ? 'hq' : farm?.farm?.id;
  const changed = farm?.features?.join() ?? '';
  const [menu, setMenu] = useState<Section[] | null>(null);
  useEffect(() => {
    if (!id) return;
    let live = true;
    void read<Section[]>(`menu.${id}`).then(m => { if (live && m) setMenu(x => x ?? m); })
      .then(() => api<{ menu: Section[] }>(`menu?panel=${panel}`)).then(r => { void write(`menu.${id}`, r.menu); if (live) setMenu(r.menu); }).catch(() => undefined);
    return () => { live = false; };
  }, [id, panel, changed]);
  return menu;
}
