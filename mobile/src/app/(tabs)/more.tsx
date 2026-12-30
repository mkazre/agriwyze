import { useState } from 'react';
import { day, useFarm } from '@/lib/farm';
import { tools } from '@/lib/places';
import { Button, Card, go, Line, Screen, T } from '@/ui';

const ON_TABS = ['/doctor', '/community', '/money'];

export default function More() {
  const { farm, farms, signOut, waiting, locked } = useFarm();
  const [all, setAll] = useState(false);
  const [sure, setSure] = useState(false);
  const list = farm?.user ? tools(farm).filter(t => !ON_TABS.includes(t.tool.to)) : [];
  const later = list.filter(t => !t.ready);
  const ends = farm?.plan?.state === 'trial' ? `Free trial until ${day(farm.plan.ends!)}` : farm?.plan?.ends ? `Paid until ${day(farm.plan.ends!)}` : '';
  return (
    <Screen>
      {list.length > 0 && <Card title="Tools">
        {list.filter(t => t.ready || all).map(({ tool }) => <Line key={tool.to} icon={tool.icon} title={tool.name} about={tool.about} onPress={() => go(tool.to)} />)}
        {later.length > 0 && !all && <Button kind="alt" title={`Show every tool (${later.length} more)`} onPress={() => setAll(true)} />}
      </Card>}
      <Card title="Help">
        <Line icon="mail" title="Help tickets" about="Ask our team anything. A person answers." badge={farm?.answers ? 'New answer' : undefined} onPress={() => go('/support')} />
        <Line icon="flag" title="Getting started" about="Your setup steps and how much you see" onPress={() => go('/setup')} />
        <Line icon="sun" title="Guided tour" about="A short walk through every tool" onPress={() => go('/tour')} />
        <Line icon="book" title="About our information" about="Where our figures come from, and how your data is used" onPress={() => go('/information')} />
      </Card>
      {farm?.user && <Card title={farm.farm.name} icon="home">
        <T soft>{farm.plan.name ? `${farm.plan.name} package. ${ends}` : ''}</T>
        <Line icon="home" title="Your farms" about={farms.length > 1 ? `Change to another of your ${farms.length} farms, or add one` : 'Add another farm, with everything of its own'} onPress={() => go('/farms')} />
        {farm.farm.owner && <Line icon="sliders" title="About your farm" about="District, size and experience" onPress={() => go('/welcome')} />}
        {farm.areas.includes('settings') && <Line icon="flag" title="Where your farm is" about={farm.farm.pinned ? 'Pinned on the map' : 'Address and map pin, for your own weather'} onPress={() => go('/place')} />}
        <T soft>Invoices, reports, team and package are in your browser, at {farm.farm.address}. The same email signs you in.</T>
      </Card>}
      {waiting > 0 && !locked && <T soft>{`${waiting} saved on this phone must be sent before you sign out.`}</T>}
      <Button kind="alt" icon="logout" title={sure ? `Yes, sign out and lose ${waiting} unsent` : 'Sign out'} disabled={waiting > 0 && !locked} onPress={() => (waiting > 0 && !sure ? setSure(true) : void signOut())} />
    </Screen>
  );
}
