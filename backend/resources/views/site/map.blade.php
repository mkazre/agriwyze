<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,user-scalable=no"><meta name="robots" content="noindex"><title>Map</title>
<link rel="stylesheet" href="/vendor/maplibre/maplibre-gl.css">
<style>html,body,#map{margin:0;height:100%;font:14px system-ui,sans-serif}.credit{position:fixed;right:0;bottom:0;z-index:2;background:#fffc;padding:2px 6px;font-size:11px;color:#333}#sorry{padding:20px}</style></head>
<body><div id="map" data-lat="{{ $lat }}" data-lon="{{ $lon }}" data-zoom="{{ $zoom }}" data-pinned="{{ $pinned ? 1 : '' }}" data-style="{{ config('maps.style') }}"></div><div class="credit">OpenFreeMap © OpenMapTiles, data from OpenStreetMap</div>
<script type="module">
const box = document.getElementById('map'), d = box.dataset;
// The app around this page is told where the pin is. Nothing else is shared.
const tell = o => { const t = JSON.stringify(o); window.ReactNativeWebView ? window.ReactNativeWebView.postMessage(t) : parent !== window && parent.postMessage(t, '*'); };
try {
  const { pinMap } = await import('/js/map.js');
  pinMap(box, { style: d.style, lat: +d.lat, lon: +d.lon, zoom: +d.zoom, pinned: !!d.pinned, moved: (lat, lon) => tell({ lat, lon }) });
} catch { box.innerHTML = '<p id="sorry">The map could not open here. Search for your address, or use where you are now.</p>'; }
</script></body></html>
