// The map used to pin a farm. Loaded only on pages that show it.
import { Map, Marker, NavigationControl } from '/vendor/maplibre/maplibre-gl.mjs';

/** Tap the map or drag the pin. moved(lat, lon) is called for both. */
export function pinMap(box, { style, lat, lon, zoom, pinned, moved }) {
  const map = new Map({ container: box, style, center: [lon, lat], zoom: pinned ? 14 : zoom, attributionControl: false, dragRotate: false, pitchWithRotate: false, cooperativeGestures: false });
  map.touchZoomRotate.disableRotation();
  map.addControl(new NavigationControl({ showCompass: false }), 'top-right');
  const pin = new Marker({ color: '#0b6b45', draggable: true });
  const put = (a, o, tell) => {
    pin.setLngLat([o, a]).addTo(map);
    pin.getElement().setAttribute('aria-label', 'Your farm. Drag to move it');
    if (tell) moved(+a.toFixed(6), +o.toFixed(6));
  };
  if (pinned) put(lat, lon);
  map.on('click', e => put(e.lngLat.lat, e.lngLat.wrap().lng, true));
  pin.on('dragend', () => { const p = pin.getLngLat().wrap(); moved(+p.lat.toFixed(6), +p.lng.toFixed(6)); });
  return {
    go(a, o, close = 15) { put(a, o, true); map.jumpTo({ center: [o, a], zoom: close }); },
    clear() { pin.remove(); },
  };
}
