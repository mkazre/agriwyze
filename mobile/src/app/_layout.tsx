import { Manrope_500Medium, Manrope_600SemiBold, Manrope_700Bold, Manrope_800ExtraBold, useFonts } from '@expo-google-fonts/manrope';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { FarmProvider, useFarm } from '@/lib/farm';
import { C, F } from '@/ui';

function Routes() {
  const { state } = useFarm();
  if (state === 'loading') return null;
  return (
    <Stack screenOptions={{ headerTintColor: C.ink, headerStyle: { backgroundColor: C.bg }, headerShadowVisible: false, headerTitleStyle: { fontFamily: F.heavy }, headerBackButtonDisplayMode: 'minimal' }}>
      <Stack.Protected guard={state === 'in'}>
        <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
        <Stack.Screen name="cycle/[id]" options={{ title: 'Daily record' }} />
        <Stack.Screen name="scan/[id]" options={{ title: 'Doctor' }} />
        <Stack.Screen name="animal" options={{ title: 'Find an animal' }} />
        <Stack.Screen name="tools/index" options={{ title: 'Calculators' }} />
        <Stack.Screen name="tools/[key]" options={{ title: 'Calculator' }} />
        <Stack.Screen name="feeding/[type]" options={{ title: 'Feeding plan' }} />
        <Stack.Screen name="community/[slug]" options={{ title: 'Community' }} />
        <Stack.Screen name="post/[id]" options={{ title: 'Post' }} />
        <Stack.Screen name="ask" options={{ title: 'Profit adviser' }} />
      </Stack.Protected>
      <Stack.Protected guard={state === 'out'}><Stack.Screen name="login" options={{ headerShown: false }} /></Stack.Protected>
    </Stack>
  );
}
export default function Layout() {
  const [ready, failed] = useFonts({ Manrope_500Medium, Manrope_600SemiBold, Manrope_700Bold, Manrope_800ExtraBold });
  // If a font cannot load, carry on with the phone's own.
  if (!ready && !failed) return null;
  return <FarmProvider><StatusBar style="dark" /><Routes /></FarmProvider>;
}
