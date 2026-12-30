<?php

/*
| The map and the address search used to pin a farm. Neither needs a key.
| An address is sent out only when someone presses Search, and only from our server: no name, email or farm goes with it.
| Both can point at a service of our own later, by changing the addresses in .env.
*/
return [
    'on' => (bool) env('MAPS_ON', true),
    'search' => env('MAP_SEARCH_URL', 'https://photon.komoot.io/api/'),
    'style' => env('MAP_STYLE_URL', 'https://tiles.openfreemap.org/styles/liberty'),
];
