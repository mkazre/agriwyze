<?php

/*
| Device profiles. "path" says how data arrives:
|  ble     - the phone reads the device over Bluetooth LE and syncs readings
|  hid     - the device types into a focused field, like a keyboard
|  lorawan - a LoRaWAN network server calls our webhook
|  http    - a gateway or microcontroller posts JSON
| "source" is where the byte layout was confirmed.
*/
return [
    'profiles' => [
        'bthome' => ['name' => 'BTHome v2 Bluetooth sensor', 'path' => 'ble', 'source' => 'https://bthome.io/format/'],
        'ble_thermometer' => ['name' => 'Bluetooth thermometer (standard Health Thermometer service)', 'path' => 'ble', 'source' => 'Bluetooth SIG service 0x1809'],
        'rfid_hid' => ['name' => 'ISO 11784/11785 ear tag reader (keyboard mode)', 'path' => 'hid', 'source' => 'Supplier manual, BLE01 reader'],
        'manual' => ['name' => 'Any instrument, typed by hand', 'path' => 'hid', 'source' => null],
        'dragino_lse01' => ['name' => 'Dragino LSE01 soil moisture, temperature and EC', 'path' => 'lorawan', 'source' => 'https://docs.dragino.com/docs/LoRaWAN-End-Node/soil-agriculture-sensors/lse01/'],
        'zoko_soil7' => ['name' => 'NBL-S-TMC-7 seven-in-one soil probe (RS485)', 'path' => 'lorawan', 'source' => 'NBL-S-TMC-7 manual'],
        'dfrobot_soil4' => ['name' => 'DFRobot SEN0604 four-in-one soil probe (RS485)', 'path' => 'lorawan', 'source' => 'https://wiki.dfrobot.com/sen0604/'],
        'seeed_nh3' => ['name' => 'Seeed S-NH3-01 ammonia, temperature and humidity (RS485)', 'path' => 'lorawan', 'source' => 'S-NH3-01 datasheet'],
        'generic_json' => ['name' => 'Any device that can post JSON', 'path' => 'http', 'source' => null],
        'network_server' => ['name' => 'LoRaWAN network server (one webhook for all devices)', 'path' => 'lorawan', 'source' => null],
    ],

    // metric => [label, unit, lowest believable, highest believable]
    'metrics' => [
        'temperature' => ['Temperature', '°C', -40, 85],
        'body_temperature' => ['Body temperature', '°C', 25, 46],
        'humidity' => ['Humidity', '%', 0, 100],
        'soil_moisture' => ['Soil moisture', '%', 0, 100],
        'soil_temperature' => ['Soil temperature', '°C', -40, 80],
        'ec' => ['Soil conductivity', 'µS/cm', 0, 20000],
        'ph' => ['pH', '', 0, 14],
        'nitrogen' => ['Nitrogen (estimate)', 'mg/kg', 0, 2000],
        'phosphorus' => ['Phosphorus (estimate)', 'mg/kg', 0, 2000],
        'potassium' => ['Potassium (estimate)', 'mg/kg', 0, 2000],
        'ammonia' => ['Ammonia', 'ppm', 0, 100],
        'co2' => ['Carbon dioxide', 'ppm', 0, 20000],
        'weight' => ['Weight', 'kg', 0, 5000],
        'grain_moisture' => ['Grain moisture', '%', 0, 60],
        'milk_fat' => ['Milk fat', '%', 0, 20],
        'milk_snf' => ['Milk solids-not-fat', '%', 0, 20],
        'dissolved_oxygen' => ['Dissolved oxygen', 'mg/L', 0, 25],
        'rainfall' => ['Rain', 'mm', 0, 500],
    ],

    // These probes derive N, P and K from conductivity, so the figures are estimates only.
    'indicative' => ['nitrogen', 'phosphorus', 'potassium'],
];
