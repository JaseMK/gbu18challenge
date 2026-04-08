(function () {
  const data = window.GBU18 || {};
  const wps = data.waypoints || [];
  if (!wps.length) return;

  // Build a LineString through the waypoints (placeholder route — replace with GPX later)
  const coords = wps.map(w => [w.lon, w.lat]);
  const route = { type: 'Feature', geometry: { type: 'LineString', coordinates: coords } };

  const map = new maplibregl.Map({
    container: 'map',
    style: 'https://tiles.openfreemap.org/styles/liberty',
    center: coords[Math.floor(coords.length / 2)],
    zoom: 4.2,
  });

  map.on('load', () => {
    map.addSource('route', { type: 'geojson', data: route });
    map.addLayer({
      id: 'route-line',
      type: 'line',
      source: 'route',
      paint: { 'line-color': '#ffcb05', 'line-width': 4, 'line-opacity': 0.85 },
    });

    // Waypoint markers
    wps.forEach(w => {
      const el = document.createElement('div');
      el.className = 'wp-marker' + (w.unlocked ? ' unlocked' : '');
      el.style.cssText =
        'width:14px;height:14px;border-radius:50%;border:2px solid #fff;' +
        'background:' + (w.unlocked ? '#ffcb05' : '#7d92a3') + ';';
      new maplibregl.Marker({ element: el })
        .setLngLat([w.lon, w.lat])
        .setPopup(new maplibregl.Popup({ offset: 12 }).setText(w.name + ' — ' + w.cum_km + ' km'))
        .addTo(map);
    });

    // Progress marker along the route using turf
    const fraction = Math.max(0, Math.min(1, data.progressFraction || 0));
    if (fraction > 0 && window.turf) {
      const totalKm = turf.length(route, { units: 'kilometers' });
      const point = turf.along(route, totalKm * fraction, { units: 'kilometers' });
      const el = document.createElement('div');
      el.style.cssText =
        'width:22px;height:22px;border-radius:50%;border:3px solid #fff;' +
        'background:#c8102e;box-shadow:0 0 0 4px rgba(200,16,46,.3);';
      new maplibregl.Marker({ element: el })
        .setLngLat(point.geometry.coordinates)
        .addTo(map);
    }

    // Fit map to route
    const b = coords.reduce((bb, c) => bb.extend(c), new maplibregl.LngLatBounds(coords[0], coords[0]));
    map.fitBounds(b, { padding: 40, duration: 0 });
  });
})();
