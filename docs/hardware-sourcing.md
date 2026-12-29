# Hardware to source from China

Researched 25 December 2026. Prices are list prices without shipping, duty or VAT. No device has been tested with the app: decoders were checked against the makers' published examples. Buy one sample of each before ordering stock.

## Buy first

| Device | Maker or seller | Price found | How it reaches the app |
|---|---|---|---|
| Room temperature and humidity | Xiaomi LYWSD03MMC with the open pvvx firmware, set to BTHome v2 | Not checked | Phone, Bluetooth |
| Ear tag reader (134.2 kHz) | Shenzhen A.N.G Technology BLE01 | US$300, minimum 1 | Pairs as a Bluetooth keyboard |
| Poultry house ammonia | Seeed S-NH3-01, 0 to 100 ppm | Not checked | Wired to a Dragino RS485-LN, then LoRaWAN |
| Soil moisture, temperature, conductivity | Dragino LSE01 | About GBP 107.60 (UK shop) | LoRaWAN |
| Sensor bridge | Dragino RS485-LN | US$38 to 59 | LoRaWAN, up to 15 sensors |
| Gateway | Dragino LPS8N, EU868 | EUR 129 to 180 | Internet |
| Grain moisture meter | MC-7825S | About US$70 | Type the reading in |

## Not ready to buy

- **Animal thermometer.** The app reads the standard Bluetooth Health Thermometer service (0x1809). I found no Chinese veterinary supplier that confirms it. Ask: "Does it use GATT service 0x1809 and characteristic 0x2A1C?" A human thermometer that does is not made for rectal use in animals.
- **Livestock scale.** Yaohua XK3190 indicators send weight over RS232 and need a Bluetooth adapter. The app has no decoder for them yet, so type weights in.
- **Milk analyser.** I found no Chinese Bluetooth model with a confirmed price. Milkotester Master Eco has Bluetooth but is Bulgarian.

## Do not buy for fertiliser decisions

Cheap "7-in-1 NPK" soil probes. One maker's own manual says N, P and K are calculated from conductivity and cannot measure true content. A CGIAR trial found R² between 0.00006 and 0.25 against a laboratory. The app marks these readings as indicative. Use a laboratory soil test.

## Three traps

1. **Livestock tags are 134.2 kHz** (ISO 11784/11785, FDX-B or HDX), not UHF. UHF readers will not read them.
2. **Radio approval.** POTRAZ type approval is needed in Zimbabwe. I could not confirm that 868 MHz LoRaWAN is licence-exempt. Get this in writing before importing gateways.
3. **iPhones hide a sensor's real address.** A Bluetooth sensor added on one iPhone must be added again on another. Android phones share it.

## Ask every supplier

- Is the protocol document or register map available before payment?
- Can readings be used without your cloud or app?
- Do you have CE or RED test reports for POTRAZ?
- What are the calibration method, sensor life and spare part prices?

## Sources

- BTHome format: https://bthome.io/format/
- BLE01 reader: https://ang-top.en.made-in-china.com/product/uyLxicbUbzkK/China-Bluetooth-Portable-Animal-Ear-Tag-RFID-Reader-Fdx-Hdx-Instruction.html
- Dragino LSE01: https://docs.dragino.com/docs/LoRaWAN-End-Node/soil-agriculture-sensors/lse01/
- DFRobot SEN0604 soil sensor: https://wiki.dfrobot.com/sen0604/docs/20297
- CGIAR soil probe trial: https://cgspace.cgiar.org/server/api/core/bitstreams/fe955214-2ee7-490a-9f63-1d5a7fa09f96/content
