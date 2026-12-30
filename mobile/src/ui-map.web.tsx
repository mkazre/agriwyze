import { createElement, useEffect, useRef } from 'react';
import { API } from '@/lib/farm';

type Pin = { lat: number; lon: number };
type MapAt = Pin & { zoom: number; pinned: boolean };

/** The same map page in a browser. */
export function PinMap({ at, onPin }: { at: MapAt; onPin: (p: Pin) => void }) {
  const tell = useRef(onPin);
  useEffect(() => { tell.current = onPin; });
  useEffect(() => {
    const hear = (e: MessageEvent) => {
      if (e.origin !== new URL(API).origin) return;
      try { const p = JSON.parse(String(e.data)) as Pin; if (Number.isFinite(p.lat) && Number.isFinite(p.lon)) tell.current(p); } catch { /* not from the map */ }
    };
    window.addEventListener('message', hear);
    return () => window.removeEventListener('message', hear);
  }, []);
  return createElement('iframe', { title: 'Map. Tap to pin your farm', src: `${API}/map?lat=${at.lat}&lon=${at.lon}&zoom=${at.zoom}&pinned=${at.pinned ? 1 : 0}`, style: { width: '100%', height: 360, border: '1px solid #e2e8e4', borderRadius: 16 } });
}
