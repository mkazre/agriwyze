import { useState } from 'react';
import { route } from './lib/pages';
import type { Section } from './lib/menu';
import { Button, Card, Field, go, Line, T } from './ui';

/** The sections of the website's menu, with a box to find any page. */
export function MenuList({ menu, skip = [] }: { menu: Section[] | null; skip?: string[] }) {
  const [q, setQ] = useState('');
  const [all, setAll] = useState(false);
  if (!menu) return <T soft>Opening your menu.</T>;
  const find = q.trim().toLowerCase();
  const later = menu.flatMap(s => s.links).filter(l => !l.ready && !skip.includes(l.url)).length;
  const list = menu.map(s => ({ ...s, links: s.links.filter(l => find ? `${l.name} ${l.about}`.toLowerCase().includes(find) : !skip.includes(l.url) && (l.ready || all)) })).filter(s => s.links.length);
  return <>
    <Field label="Find a page" placeholder="Type a name, such as tasks or invoice" value={q} onChangeText={setQ} autoCorrect={false} />
    {list.map(s => <Card key={s.name} title={s.name} icon={s.icon}>{s.links.map(l => <Line key={l.url} icon={l.icon} title={l.name} about={l.about} onPress={() => { const to = route(l.url); if (to) go(to); }} />)}</Card>)}
    {find !== '' && !list.length && <T soft>No page with that name.</T>}
    {later > 0 && !all && !find && <Button kind="alt" title={`Show every tool (${later} more)`} onPress={() => setAll(true)} />}
  </>;
}
