import { View } from 'react-native';
import { WebView } from 'react-native-webview';
import { API } from '@/lib/farm';
import { C } from '@/ui';

export type Pin = { lat: number; lon: number };
export type MapAt = Pin & { zoom: number; pinned: boolean };
export const mapUrl = (a: MapAt) => `${API}/map?lat=${a.lat}&lon=${a.lon}&zoom=${a.zoom}&pinned=${a.pinned ? 1 : 0}`;
/** What the map page says, checked: anything else is ignored. */
export const readPin = (text: unknown): Pin | null => { try { const p = JSON.parse(String(text)) as Pin; return Number.isFinite(p.lat) && Number.isFinite(p.lon) ? { lat: p.lat, lon: p.lon } : null; } catch { return null; } };

/** Our own map page. A new "at" opens it at another place. Tap it or drag the pin. */
export function PinMap({ at, onPin }: { at: MapAt; onPin: (p: Pin) => void }) {
  return (
    <View style={{ height: 360, borderRadius: 16, overflow: 'hidden', borderWidth: 1, borderColor: C.line }}>
      <WebView source={{ uri: mapUrl(at) }} originWhitelist={[API]} nestedScrollEnabled onShouldStartLoadWithRequest={r => r.url.startsWith(API)} onMessage={e => { const p = readPin(e.nativeEvent.data); if (p) onPin(p); }} />
    </View>
  );
}
