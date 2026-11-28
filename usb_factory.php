<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Usb_model::class, function (Faker\Generator $faker) {
    $devices = [
        ['name' => 'USB3.1 Hub', 'type' => 'Hub', 'manufacturer' => 'Apple Inc.', 'vendor_id' => '0x05ac', 'product_id' => '0x8007', 'speed' => 'Up to 5 Gb/s', 'bps' => 5000000000, 'power' => 900, 'used' => 0],
        ['name' => 'USB Optical Mouse', 'type' => 'Mouse', 'manufacturer' => 'Logitech', 'vendor_id' => '0x046d', 'product_id' => '0xc077', 'speed' => 'Up to 12 Mb/s', 'bps' => 12000000, 'power' => 100, 'used' => 98],
        ['name' => 'USB Keyboard', 'type' => 'Keyboard', 'manufacturer' => 'Apple Inc.', 'vendor_id' => '0x05ac', 'product_id' => '0x0250', 'speed' => 'Up to 12 Mb/s', 'bps' => 12000000, 'power' => 100, 'used' => 50],
        ['name' => 'USB Mass Storage', 'type' => 'Storage', 'manufacturer' => 'SanDisk', 'vendor_id' => '0x0781', 'product_id' => '0x5591', 'speed' => 'Up to 5 Gb/s', 'bps' => 5000000000, 'power' => 500, 'used' => 200],
        ['name' => 'USB Audio Device', 'type' => 'Audio/Video', 'manufacturer' => 'Focusrite', 'vendor_id' => '0x1235', 'product_id' => '0x8200', 'speed' => 'Up to 480 Mb/s', 'bps' => 480000000, 'power' => 500, 'used' => 150],
    ];
    $d = $faker->randomElement($devices);
    $connected = $faker->boolean(80);

    return [
        'name' => $d['name'],
        'type' => $d['type'],
        'manufacturer' => $d['manufacturer'],
        'vendor_id' => $d['vendor_id'],
        'device_speed' => $d['speed'],
        'internal' => $faker->boolean(20) ? 1 : 0,
        'media' => $d['type'] === 'Storage' ? 1 : 0,
        'bus_power' => $d['power'],
        'bus_power_used' => $d['used'],
        'extra_current_used' => 0,
        'usb_serial_number' => strtoupper($faker->bothify('????????')),
        'printer_id' => '',
        'device_speed_bps' => $d['bps'],
        'timestamp' => $faker->dateTimeBetween('-30 days')->format('U'),
        'connected' => $connected ? 1 : 0,
        'product_id' => $d['product_id'],
        'product_version' => $faker->numerify('#.#'),
        'location_id' => '0x' . $faker->regexify('[0-9a-f]{8}'),
        'parent_hub' => $faker->boolean(40) ? 'USB3.1 Hub' : '',
        'parent_location_id' => $faker->boolean(40) ? '0x' . substr(md5('hub'), 0, 8) : '',
    ];
});
