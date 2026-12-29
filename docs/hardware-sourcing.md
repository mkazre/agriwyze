# Hardware list for suppliers in China, with Agriwyze branding

Researched 25 and 29 December 2026. Prices are list prices without shipping, duty or VAT.
**No device has been tested with the app yet.** The decoders were checked against the makers' published examples. Buy one sample of each before you order stock or pay for branding.

## A. Works with the platform today

Each line is what the software can already read.

| # | Tool | What it must do to work | Supplier to start with | Price or minimum found | Branding |
|---|---|---|---|---|---|
| 1 | House or store thermometer and humidity sensor | Bluetooth LE, broadcasts **BTHome v2, not encrypted** | Any Bluetooth sensor maker willing to load BTHome v2. Xiaomi LYWSD03MMC with open firmware works for tests, but do not rebrand a Xiaomi | One maker of similar loggers lists US$9 at 50 pieces, own logo from 500 | Logo, colour, box |
| 2 | Ear tag reader stick | **134.2 kHz, ISO 11784/11785, FDX-B and HDX**, Bluetooth **keyboard (HID)** mode | Shenzhen A.N.G Technology (BLE01), Hornta | US$300 for one BLE01. A.N.G lists customisation, Hornta lists OEM | Logo, grip colour, start-up screen, box |
| 3 | Ear tags | 134.2 kHz FDX-B or HDX, never UHF | Ask the reader supplier to quote both together | Not checked | Laser print: logo, number and barcode |
| 4 | Hanging or platform scale for animals and bags | Broadcasts **weight as BTHome v2** (object 0x06, kg). A scale with only a screen also works: type the weight | Fujian Keda Scales, Locosc (lists Bluetooth and RS232), Santwell | Santwell: own logo from 50. A Danko weigh bar set lists at US$460 to 480 | Logo on the display panel, manual, box |
| 5 | Body thermometer for animals | Bluetooth **Health Thermometer service 0x1809, characteristic 0x2A1C**, made for rectal use in animals | No supplier confirmed yet | Not found | Logo, case |
| 6 | Poultry house ammonia sensor | RS485 Modbus RTU, 0 to 100 ppm, with register map | Seeed S-NH3-01 works now. For own brand: Shandong Renke (RS-NH3), Foshan Yezon | Renke minimum 100, Yezon minimum 2 | Label, housing colour |
| 7 | Soil moisture, temperature and conductivity sensor | LoRaWAN, EU868 | Dragino LSE01 | About GBP 107.60 in a UK shop | Label. Ask Dragino for OEM terms |
| 8 | Soil probe, 4 in 1 (moisture, temperature, conductivity, pH) | RS485 Modbus, wired to number 9 | DFRobot SEN0604 or the factory behind it | Not checked | Label |
| 9 | Sensor bridge, up to 15 wired sensors | LoRaWAN, EU868, RS485 in | Dragino RS485-LN | US$38 to 59 | Label, box |
| 10 | LoRaWAN gateway for the farm | EU868, sends to a network server | Dragino LPS8N | EUR 129 to 180 | Label, start page |
| 11 | Grain moisture meter | Any. The reading is typed in | MC-7825S and similar | About US$70 | Logo, pouch |
| 12 | Milk analyser, pH and oxygen meters, rain gauge, weigh tape | Any. The reading is typed in | Several | Not checked | Logo, pouch |
| 13 | Any other sensor with internet | Posts JSON over HTTPS with our device key | Any maker with open firmware | - | Full |

Numbers 6 and 8 need number 9, and numbers 7 and 9 need number 10.
A different ammonia, soil or scale model needs a small decoder first. We can write one from the supplier's protocol document, so ask for it before you pay.

## B. No electronics: easy first products for our own brand

The store can sell these now, with our logo: poultry drinkers and feeders, brooder lamps, hanging spring scales, knapsack sprayers, weigh tapes, plain ear tags and pliers, egg trays, grain bags that keep air out, hoof trimmers, milking cups for the mastitis check, footbath trays.

They carry less risk than electronics: no radio approval, no app support, small orders.

## C. Do not buy

- **"7-in-1 NPK" soil probes for fertiliser decisions.** One maker's own manual says N, P and K are calculated from conductivity. A CGIAR trial found almost no match with a laboratory. The app marks these numbers as estimates.
- **UHF readers** for livestock tags. They cannot read 134.2 kHz tags.
- **Devices that only talk to the maker's own app or cloud.**

## D. Our branding, to send with each request

- Name: **Agriwyze**. Line: *Farm for profit*.
- Mark: the leaf in a rounded square. Files: `mobile/assets/` (icons) and `backend/public/` (web).
- Colours: leaf green `#0B6B45`, lime `#C8F169`, near-black `#0E1A14`, white.
- Letters: Manrope, extra bold for the name.
- On the device: mark and name on the front, serial number and QR code on the back. Leave the maker's safety and CE marks where they are.
- In the box: a one-page guide in English, with room for Shona and Ndebele. The QR code opens our own help, never the maker's site.
- Bluetooth name: `Agriwyze-` and the last four digits of the serial number.

**Before you print anything, register the name and mark as a trade mark** in Zimbabwe (or through ARIPO) and in China. China generally gives a mark to whoever files first, and a factory could file yours.

## E. Message to a supplier

> We run a farm management platform in Zimbabwe and want to sell your [product] under our brand, Agriwyze.
>
> Please send:
> 1. Price for 1 sample, 50, 100, 500 and 1,000 pieces, FOB.
> 2. Smallest order for our logo on the product, and for our own box. Any mould or set-up cost.
> 3. The full protocol document or register map. We need it before we order.
> 4. Confirmation that readings can be used without your app, cloud or account.
> 5. [Bluetooth sensors and scales] Can the firmware broadcast BTHome v2, unencrypted? For scales, weight in kg as object 0x06.
> 6. [Tag readers] Confirm 134.2 kHz, ISO 11784/11785, FDX-B and HDX, and Bluetooth keyboard mode.
> 7. [LoRaWAN] Confirm EU868 and that we can set our own keys.
> 8. CE or RED radio test reports, and whether they stay valid under our brand name.
> 9. Accuracy, calibration method, working life of the sensor, waterproof rating, battery life, warranty and spare part prices.
> 10. Business licence, and whether you are the factory or a trader.

## F. Order of work

1. Samples of 1, 2, 4 and 6 from two suppliers each.
2. Test each with the app for two weeks on a real farm.
3. Radio approval: POTRAZ type approval in Zimbabwe. Get it in writing that 868 MHz LoRaWAN may be used. I could not confirm it.
4. Ask what duty and VAT apply, and whether trade scales need approval when animals are sold by their weight.
5. Only then order branded stock.

One more trap: iPhones hide a sensor's real address, so a Bluetooth sensor added on one iPhone must be added again on another. Android phones share it.

## Sources

- BTHome format: https://bthome.io/format/
- A.N.G BLE01 reader: https://ang-top.en.made-in-china.com/product/uyLxicbUbzkK/China-Bluetooth-Portable-Animal-Ear-Tag-RFID-Reader-Fdx-Hdx-Instruction.html
- Hornta stick reader: https://hornta.en.made-in-china.com/product/tyanZdeYfOVP/China-RFID-Ear-Tag-Bluetooth-Animal-Handle-Stick-Reader.html
- Renke ammonia sensor: https://sdrkck.en.alibaba.com/product/62246206311-813120238/CE_FCC_RoHS_ISO_Certificate_ammonia_nh3_sensor.html
- Yezon ammonia sensor: https://www.alibaba.com/product-detail/Yezon-ammonia-sensor-4-20mA-output_1600952897461.html
- Santwell animal scale: https://www.alibaba.com/product-introduction/Santwell-Customized-Animal-Scale-Cattle-Weighing_1600708568262.html
- Locosc weigh bar: https://locosc.en.made-in-china.com/product/zyQJojBlLqcC/China-Locosc-Stainless-Steel-Beam-Type-Digital-Weighing-Bar-Scale.html
- Scale makers and prices: https://www.made-in-china.com/factory/cattle-scale.html and https://m.made-in-china.com/catlist/Livestock-Weight-Scales-1059090000.html
- Bluetooth temperature loggers: https://www.alibaba.com/product-introduction/iot-bluetooth-data-logger-temperature-humidity_1600705055488.html
- Dragino LSE01: https://docs.dragino.com/docs/LoRaWAN-End-Node/soil-agriculture-sensors/lse01/
- DFRobot SEN0604: https://wiki.dfrobot.com/sen0604/docs/20297
- CGIAR soil probe trial: https://cgspace.cgiar.org/server/api/core/bitstreams/fe955214-2ee7-490a-9f63-1d5a7fa09f96/content
