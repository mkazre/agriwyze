import { Tabs } from 'expo-router/js-tabs';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { tabIcon as icon, tabLook } from '@/ui-tabs';

/** For our own team: the same app, another set of tabs. The server checks each page again. */
export default function HqLayout() {
  const bottom = useSafeAreaInsets().bottom;
  return (
    <Tabs screenOptions={tabLook(bottom)}>
      <Tabs.Screen name="index" options={{ title: 'Overview', tabBarIcon: icon('chart') }} />
      <Tabs.Screen name="customers" options={{ title: 'Customers', tabBarIcon: icon('users') }} />
      <Tabs.Screen name="tickets" options={{ title: 'Tickets', tabBarIcon: icon('mail') }} />
      <Tabs.Screen name="orders" options={{ title: 'Orders', tabBarIcon: icon('truck') }} />
      <Tabs.Screen name="more" options={{ title: 'More', tabBarIcon: icon('menu') }} />
    </Tabs>
  );
}
