import { Manrope_500Medium, Manrope_600SemiBold, Manrope_700Bold, Manrope_800ExtraBold, useFonts } from '@expo-google-fonts/manrope';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { FarmProvider, useFarm } from '@/lib/farm';
import { Taps } from '@/lib/push';
import { HelpProvider } from '@/help';
import { C, F } from '@/ui';

function Routes() {
  const { state } = useFarm();
  if (state === 'loading') return null;
  return (
    <Stack screenOptions={{ headerTintColor: C.ink, headerStyle: { backgroundColor: C.bg }, headerShadowVisible: false, headerTitleStyle: { fontFamily: F.heavy }, headerBackButtonDisplayMode: 'minimal' }}>
      <Stack.Protected guard={state === 'in'}><Stack.Screen name="(tabs)" options={{ headerShown: false }} /></Stack.Protected>
      <Stack.Protected guard={state === 'hq'}><Stack.Screen name="hq" options={{ headerShown: false }} /></Stack.Protected>
      <Stack.Protected guard={state === 'buy'}><Stack.Screen name="buy" options={{ headerShown: false }} /></Stack.Protected>
      <Stack.Protected guard={state === 'in' || state === 'hq' || state === 'buy'}><Stack.Screen name="page" options={{ title: '' }} /></Stack.Protected>
      <Stack.Protected guard={state === 'in'}>
        <Stack.Screen name="cycle/[id]" options={{ title: 'Daily record' }} />
        <Stack.Screen name="scan/[id]" options={{ title: 'Doctor' }} />
        <Stack.Screen name="animal" options={{ title: 'Find an animal' }} />
        <Stack.Screen name="tools/index" options={{ title: 'Calculators' }} />
        <Stack.Screen name="tools/[key]" options={{ title: 'Calculator' }} />
        <Stack.Screen name="feeding/[type]" options={{ title: 'Feeding plan' }} />
        <Stack.Screen name="community/[slug]" options={{ title: 'Community' }} />
        <Stack.Screen name="post/[id]" options={{ title: 'Post' }} />
        <Stack.Screen name="welcome" options={{ title: 'Your farm' }} />
        <Stack.Screen name="tour" options={{ title: 'Guided tour' }} />
        <Stack.Screen name="setup" options={{ title: 'Getting started' }} />
        <Stack.Screen name="new" options={{ title: 'Start something new' }} />
        <Stack.Screen name="devices" options={{ title: 'Devices' }} />
        <Stack.Screen name="feeding/index" options={{ title: 'Feeding guides' }} />
        <Stack.Screen name="support/index" options={{ title: 'Help tickets' }} />
        <Stack.Screen name="support/[id]" options={{ title: 'Help ticket' }} />
        <Stack.Screen name="health" options={{ title: 'Treatments and sprays' }} />
        <Stack.Screen name="weather" options={{ title: 'Weather' }} />
        <Stack.Screen name="live/[part]" options={{ title: '' }} />
        <Stack.Screen name="place" options={{ title: 'Where your farm is' }} />
        <Stack.Screen name="farms" options={{ title: 'Your farms' }} />
        <Stack.Screen name="builder/index" options={{ title: 'Farm builder' }} />
        <Stack.Screen name="builder/[type]" options={{ title: 'Your design' }} />
        <Stack.Screen name="information" options={{ title: 'About our information' }} />
      </Stack.Protected>
      <Stack.Protected guard={state === 'choose'}><Stack.Screen name="choose" options={{ title: 'Your farms' }} /></Stack.Protected>
      <Stack.Protected guard={state === 'out'}><Stack.Screen name="login" options={{ headerShown: false }} /></Stack.Protected>
    </Stack>
  );
}
export default function Layout() {
  const [ready, failed] = useFonts({ Manrope_500Medium, Manrope_600SemiBold, Manrope_700Bold, Manrope_800ExtraBold });
  // If a font cannot load, carry on with the phone's own.
  if (!ready && !failed) return null;
  return <FarmProvider><StatusBar style="dark" /><HelpProvider><Routes /><Taps /></HelpProvider></FarmProvider>;
}
