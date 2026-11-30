/**
 * The directory boards' map (stables, clinics, centers, shops): Leaflet over the tiles set in
 * config/maps.php. Loaded on demand by site.js, so only a page with a map downloads Leaflet.
 * Markers come from the page (`data-places`, the board's filters already applied); a popup links
 * to the place's page, which the app's WebView turns into its own screen.
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const OMAN = [21.5, 57];

// text and attribute values (src/href) alike: innerHTML alone leaves " as is
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text ?? '';
    return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function popup(place, viewLabel) {
    const logo = place.logo ? `<img src="${escapeHtml(place.logo)}" alt="" class="places-map-logo">` : '';
    const meta = [place.city, place.distance].filter(Boolean).map(escapeHtml).join(' · ');
    const services = place.services.length ? `<p class="places-map-services">${place.services.map(escapeHtml).join(' · ')}</p>` : '';

    return `<div class="places-map-popup">${logo}<p class="places-map-name">${escapeHtml(place.name)}</p>`
        + (meta ? `<p class="places-map-meta">${meta}</p>` : '')
        + `${services}<a href="${escapeHtml(place.url)}" class="places-map-link">${escapeHtml(viewLabel)}</a></div>`;
}

export function placesMap(root) {
    const places = JSON.parse(root.dataset.places || '[]');
    const near = root.dataset.near ? JSON.parse(root.dataset.near) : null;
    const rtl = document.documentElement.dir === 'rtl';
    const colour = getComputedStyle(document.documentElement).getPropertyValue('--color-warm-600').trim() || '#e06f0f';

    const map = L.map(root, { zoomControl: false, scrollWheelZoom: false });
    L.control.zoom({ position: rtl ? 'topleft' : 'topright' }).addTo(map);
    // Leaflet's prefix is a Ukrainian flag + "Leaflet": the tiles' own credit is what their licence asks for
    map.attributionControl.setPrefix(false);
    // the app draws its tab bar over the bottom of a full-screen map: there the credit goes to the
    // top, on the side the zoom buttons leave free
    const fullscreen = root.dataset.fullscreen !== undefined;
    const corner = fullscreen ? (rtl ? 'topright' : 'topleft') : (rtl ? 'bottomleft' : 'bottomright');
    map.attributionControl.setPosition(corner);
    L.tileLayer(root.dataset.tiles, { attribution: root.dataset.attribution, maxZoom: 19 }).addTo(map);

    const points = places.map((place) => {
        L.circleMarker([place.lat, place.lng], { radius: 9, color: '#fff', weight: 2, fillColor: colour, fillOpacity: 1 })
            .bindPopup(popup(place, root.dataset.viewLabel), { minWidth: 200 })
            .addTo(map);

        return [place.lat, place.lng];
    });

    if (near) {
        L.circleMarker(near, { radius: 7, color: '#fff', weight: 3, fillColor: '#2563eb', fillOpacity: 1 })
            .bindTooltip(root.dataset.hereLabel)
            .addTo(map);
        points.push(near);
    }

    const frame = () => {
        if (points.length) {
            map.fitBounds(points, { padding: [40, 40], maxZoom: 13 });
        } else {
            map.setView(OMAN, 6);
        }
    };
    frame();

    // the app's WebView can size the page after the map was made (Leaflet then loads tiles for the
    // first, smaller box and frames the pins for it): measure again whenever the box changes, and
    // frame the pins again until the person moves the map themselves
    let moved = false;
    map.on('dragstart', () => { moved = true; });
    root.querySelector('.leaflet-control-zoom')?.addEventListener('click', () => { moved = true; });
    new ResizeObserver(() => {
        map.invalidateSize();
        if (!moved) frame();
    }).observe(root);
}
