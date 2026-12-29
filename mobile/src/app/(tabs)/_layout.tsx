import { Tabs } from 'expo-router/js-tabs';
import { Text } from 'react-native';
import { useFarm } from '@/lib/farm';
import { C } from '@/ui';

function icon(glyph: string) {
  return function TabIcon({ focused }: { focused: boolean }) {
    return <Text style={{ fontSize: 21, opacity: focused ? 1 : 0.55 }}>{glyph}</Text>;
  };
}

export default function TabsLayout() {
  const { can } = useFarm();
  return (
    <Tabs screenOptions={{ headerStyle: { backgroundColor: C.deep }, headerTintColor: '#fff', tabBarActiveTintColor: C.leaf, tabBarInactiveTintColor: C.soft }}>
      <Tabs.Screen name="index" options={{ title: 'Today', tabBarIcon: icon('☀️') }} />
      <Tabs.Screen name="doctor" options={{ title: 'Doctor', tabBarIcon: icon('🩺'), href: can('doctor') ? undefined : null }} />
      <Tabs.Screen name="community" options={{ title: 'Community', tabBarIcon: icon('👥') }} />
      <Tabs.Screen name="money" options={{ title: 'Money', tabBarIcon: icon('💵'), href: can('finance') ? undefined : null }} />
      <Tabs.Screen name="devices" options={{ title: 'Devices', tabBarIcon: icon('📡') }} />
    </Tabs>
  );
}
