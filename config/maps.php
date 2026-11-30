<?php

// The website's map (Leaflet). OpenStreetMap's own tiles are for light use only: when traffic grows,
// point MAP_TILES at a keyed provider (MapTiler, Stadia) and set its attribution.
return [
    'tiles' => env('MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'attribution' => env('MAP_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'),
];
