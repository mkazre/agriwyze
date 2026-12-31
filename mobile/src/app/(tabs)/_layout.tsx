import { Tabs } from 'expo-router/js-tabs';
import { View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFarm } from '@/lib/farm';
import { C, Icon } from '@/ui';
import { tabIcon as icon, tabLook } from '@/ui-tabs';

// Doctor is the camera: always solid, and in the middle where a thumb rests.
function DoctorIcon() {
  return <View style={{ width: 56, height: 40, marginTop: -10, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: C.leaf }}><Icon name="camera" size={24} color="#fff" /></View>;
}

/** The login decides: the farm, the role in it and its package choose what is here. */
export default function TabsLayout() {
  const { can, has, farm } = useFarm();
  const company = !!farm?.farm?.company; // our own books: no crops, no Doctor
  const money = can('finance') && has('finance.cash');
  const bottom = useSafeAreaInsets().bottom;
  return (
    <Tabs screenOptions={tabLook(bottom)}>
      <Tabs.Screen name="index" options={{ title: company ? 'Books' : 'Today', tabBarIcon: icon(company ? 'book' : 'sun') }} />
      <Tabs.Screen name="community" options={{ title: 'Community', tabBarIcon: icon('chat'), href: has('community') && !company ? undefined : null }} />
      <Tabs.Screen name="doctor" options={{ title: 'Doctor', tabBarIcon: DoctorIcon, href: can('doctor') && has('doctor') && !company ? undefined : null }} />
      <Tabs.Screen name="money" options={{ title: 'Money', tabBarIcon: icon('wallet'), href: money ? undefined : null }} />
      <Tabs.Screen name="care" options={{ title: 'Treatments', tabBarIcon: icon('drop'), href: !money && can('production') && has('health') ? undefined : null }} />
      <Tabs.Screen name="more" options={{ title: 'More', tabBarIcon: icon('menu'), tabBarBadge: farm?.answers || undefined }} />
    </Tabs>
  );
}
