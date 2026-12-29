import { Tabs } from 'expo-router/js-tabs';
import { Text, View, type ColorValue } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFarm } from '@/lib/farm';
import { C, F, Icon, type IconName } from '@/ui';

const icon = (name: IconName) => function TabIcon({ focused }: { focused: boolean }) {
  return <View style={{ width: 52, height: 30, borderRadius: 15, alignItems: 'center', justifyContent: 'center', backgroundColor: focused ? C.leafL : 'transparent' }}><Icon name={name} size={22} color={focused ? C.leaf : C.soft} /></View>;
};
// Doctor is the camera: always solid, and in the middle where a thumb rests.
function DoctorIcon() {
  return <View style={{ width: 56, height: 40, marginTop: -10, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: C.leaf }}><Icon name="camera" size={24} color="#fff" /></View>;
}

// Our own label, so a long word such as Community is never cut off on a narrow phone.
const label = ({ color, children }: { color: ColorValue; children: string }) => <Text maxFontSizeMultiplier={1.2} style={{ color, fontFamily: F.bold, fontSize: 11, lineHeight: 16, width: 72, textAlign: 'center' }}>{children}</Text>;

export default function TabsLayout() {
  const { can, has, farm } = useFarm();
  const bottom = useSafeAreaInsets().bottom;
  return (
    <Tabs screenOptions={{ headerStyle: { backgroundColor: C.bg }, headerShadowVisible: false, headerTintColor: C.ink, headerTitleStyle: { fontFamily: F.heavy, fontSize: 24 }, tabBarActiveTintColor: C.leaf, tabBarInactiveTintColor: C.soft, tabBarStyle: { height: 70 + bottom, paddingTop: 8, paddingBottom: bottom + 6 }, tabBarItemStyle: { paddingHorizontal: 0 }, tabBarLabel: label }}>
      <Tabs.Screen name="index" options={{ title: 'Today', tabBarIcon: icon('sun') }} />
      <Tabs.Screen name="community" options={{ title: 'Community', tabBarIcon: icon('chat'), href: has('community') ? undefined : null }} />
      <Tabs.Screen name="doctor" options={{ title: 'Doctor', tabBarIcon: DoctorIcon, href: can('doctor') && has('doctor') ? undefined : null }} />
      <Tabs.Screen name="money" options={{ title: 'Money', tabBarIcon: icon('wallet'), href: can('finance') && has('finance.cash') ? undefined : null }} />
      <Tabs.Screen name="more" options={{ title: 'More', tabBarIcon: icon('menu'), tabBarBadge: farm?.answers || undefined }} />
    </Tabs>
  );
}
