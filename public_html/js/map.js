/**
 * Leaflet + OSRM helpers shared by the client and courier pages.
 * OSRM (Open Source Routing Machine) returns the real road path through several points.
 */
const PandaMap = {
    FEUP: [41.1778, -8.5980],

    create(elementId) {
        const map = L.map(elementId).setView(PandaMap.FEUP, 13);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);
        return map;
    },

    /** Numbered marker (1, 2, 3...) used for the stops of a route. */
    numberedMarker(latLng, number, color) {
        const icon = L.divIcon({
            className: 'route-stop-icon',
            html: `<span style="background:${color}">${number}</span>`,
            iconSize: [28, 28],
            iconAnchor: [14, 14]
        });
        return L.marker(latLng, { icon });
    },

    /**
     * Draws the road route through all points ([lat, long] list) on the layer.
     * Returns { distanceKm, durationMin } or null if OSRM is unreachable (then a straight line is drawn).
     */
    async drawRoute(map, layer, points) {
        if (points.length < 2) {
            return null;
        }
        // If the route is redrawn before OSRM answers, only the newest drawing is kept.
        const drawId = (layer.drawId || 0) + 1;
        layer.drawId = drawId;
        // OSRM wants "long,lat;long,lat;..."
        const coordinates = points.map(([lat, long]) => `${long},${lat}`).join(';');
        const url = `https://router.project-osrm.org/route/v1/driving/${coordinates}?overview=full&geometries=geojson`;
        try {
            const response = await fetch(url);
            const data = await response.json();
            if (data.code !== 'Ok') {
                throw new Error(data.code);
            }
            if (layer.drawId !== drawId) {
                return null;
            }
            const route = data.routes[0];
            const line = route.geometry.coordinates.map(([long, lat]) => [lat, long]);
            L.polyline(line, { color: '#174c3b', weight: 5, opacity: 0.85 }).addTo(layer);
            map.fitBounds(layer.getBounds(), { padding: [30, 30] });
            return { distanceKm: route.distance / 1000, durationMin: route.duration / 60 };
        } catch (error) {
            if (layer.drawId !== drawId) {
                return null;
            }
            L.polyline(points, { color: '#174c3b', weight: 4, dashArray: '6 8' }).addTo(layer);
            map.fitBounds(layer.getBounds(), { padding: [30, 30] });
            return null;
        }
    }
};
