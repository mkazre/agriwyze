import { useState } from 'react';
import { day, useFarm } from '@/lib/farm';
import { useMenu } from '@/lib/menu';
import { pageLink } from '@/lib/pages';
import { MenuList } from '@/ui-menu';
import { Button, Card, go, Line, Screen, T } from '@/ui';

const ON_TABS = ['/admin', '/admin/doctor', '/admin/community'];

export default function More() {
  const { farm, farms, staff, openHq, signOut, waiting, locked } = useFarm();
  const menu = useMenu('farm');
  const [sure, setSure] = useState(false);
  const ends = farm?.plan?.state === 'trial' ? `Free trial until ${day(farm.plan.ends!)}` : farm?.plan?.ends ? `Paid until ${day(farm.plan.ends!)}` : '';
  return (
    <Screen>
      {farm?.user && <Card title={farm.farm.name} icon="home">
        {!!farm.plan.name && <T soft>{`${farm.plan.name} package. ${ends}`}</T>}
        {staff && <Line icon="chart" title="Administration" about="Customers, orders, tickets and packages" onPress={() => void openHq()} />}
        <Line icon="home" title={farms.length > 1 ? 'Change farm' : 'Your farms'} about={farms.length > 1 ? `${farms.length} farms, each with its own place, weather, records and money` : 'Add another farm, with everything of its own'} onPress={() => go('/farms')} />
        {farm.areas.includes('settings') && !farm.farm.company && <Line icon="flag" title="Where this farm is" about={farm.farm.pinned ? 'Pinned on the map' : 'Address and map pin, for its own weather'} onPress={() => go('/place')} />}
        {farm.answers > 0 && <Line icon="mail" title="Our team has answered you" badge="New" onPress={() => go('/support')} />}
        <Line icon="cart" title="Buy from other farms" about="Animals, eggs, crops and fruit, straight from the farmer" onPress={() => go(pageLink('/market'))} />
        <Line icon="truck" title="What I ordered" about="Your orders and messages with other farms" onPress={() => go(pageLink('/buyer/orders'))} />
        <Line icon="sun" title="Guided tour" about="A short walk through every tool" onPress={() => go('/tour')} />
      </Card>}
      <MenuList menu={menu} skip={farm?.farm?.company ? [] : ON_TABS} />
      {waiting > 0 && !locked && <T soft>{`${waiting} saved on this phone must be sent before you sign out.`}</T>}
      <Button kind="alt" icon="logout" title={sure ? `Yes, sign out and lose ${waiting} unsent` : 'Sign out'} disabled={waiting > 0 && !locked} onPress={() => (waiting > 0 && !sure ? setSure(true) : void signOut())} />
    </Screen>
  );
}
