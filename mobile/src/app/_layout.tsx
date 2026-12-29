import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { FarmProvider, useFarm } from '@/lib/farm';
import { C } from '@/ui';

function Routes() {
  const { state } = useFarm();
  if (state === 'loading') return null;
  return (
    <Stack screenOptions={{ headerTintColor: '#fff', headerStyle: { backgroundColor: C.deep }, headerBackButtonDisplayMode: 'minimal' }}>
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
  return <FarmProvider><StatusBar style="light" /><Routes /></FarmProvider>;
}
