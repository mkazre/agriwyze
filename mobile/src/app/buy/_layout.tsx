import { Tabs } from 'expo-router/js-tabs';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { tabIcon as icon, tabLook } from '@/ui-tabs';

/** For people who only buy: the market, what they ordered, and their account. */
export default function BuyLayout() {
  const bottom = useSafeAreaInsets().bottom;
  return (
    <Tabs screenOptions={tabLook(bottom)}>
      <Tabs.Screen name="index" options={{ title: 'Market', tabBarIcon: icon('store') }} />
      <Tabs.Screen name="orders" options={{ title: 'My orders', tabBarIcon: icon('truck') }} />
      <Tabs.Screen name="saved" options={{ title: 'Saved', tabBarIcon: icon('star') }} />
      <Tabs.Screen name="news" options={{ title: 'News', tabBarIcon: icon('bell') }} />
      <Tabs.Screen name="more" options={{ title: 'Account', tabBarIcon: icon('users') }} />
    </Tabs>
  );
}
