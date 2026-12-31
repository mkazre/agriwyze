import { Text, View, type ColorValue } from 'react-native';
import { C, F, Icon, type IconName } from './ui';

export const tabIcon = (name: IconName) => function TabIcon({ focused }: { focused: boolean }) {
  return <View style={{ width: 52, height: 30, borderRadius: 15, alignItems: 'center', justifyContent: 'center', backgroundColor: focused ? C.leafL : 'transparent' }}><Icon name={name} size={22} color={focused ? C.leaf : C.soft} /></View>;
};
// Our own label, so a long word such as Community is never cut off on a narrow phone.
const label = ({ color, children }: { color: ColorValue; children: string }) => <Text maxFontSizeMultiplier={1.2} style={{ color, fontFamily: F.bold, fontSize: 11, lineHeight: 16, width: 72, textAlign: 'center' }}>{children}</Text>;
/** The same tab bar for farmers and for our own team. */
export const tabLook = (bottom: number) => ({ headerStyle: { backgroundColor: C.bg }, headerShadowVisible: false, headerTintColor: C.ink, headerTitleStyle: { fontFamily: F.heavy, fontSize: 24 }, tabBarActiveTintColor: C.leaf, tabBarInactiveTintColor: C.soft, tabBarStyle: { height: 70 + bottom, paddingTop: 8, paddingBottom: bottom + 6 }, tabBarItemStyle: { paddingHorizontal: 0 }, tabBarLabel: label });
