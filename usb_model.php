<?php

use CFPropertyList\CFPropertyList;

class Usb_model extends \Model {

    function __construct($serial='')
    {
        parent::__construct('id', 'usb'); // Primary key, tablename
        $this->rs['id'] = '';
        $this->rs['serial_number'] = $serial;
        $this->rs['name'] = '';
        $this->rs['type'] = ''; // Mouse, Trackpad, Hub, etc.
        $this->rs['manufacturer'] = '';
        $this->rs['vendor_id'] = '';
        $this->rs['device_speed'] = ''; // USB Speed
        $this->rs['internal'] = 0; // True or False
        $this->rs['media'] = 0; // True or False
        $this->rs['bus_power'] = 0;
        $this->rs['bus_power_used'] = 0;
        $this->rs['extra_current_used'] = 0;
        $this->rs['usb_serial_number'] = ''; // USB device serial number
        $this->rs['printer_id'] = ''; // 1284 Device ID information, only used by printers
        $this->rs['device_speed_bps'] = null; 
        $this->rs['timestamp'] = null; // Unix time when the report was uploaded
        $this->rs['connected'] = 0; // True or False of if device is currently connected
        $this->rs['product_id'] = ''; // USB Product ID
        $this->rs['product_version'] = ''; // USB Product Version
        $this->rs['location_id'] = ''; // USB Location ID (physical port location)
        $this->rs['parent_hub'] = ''; // Parent USB hub name (if connected through a hub)
        $this->rs['parent_location_id'] = ''; // Parent device location_id (unique identifier for hierarchy)

        // Add local config
        configAppendFile(__DIR__ . '/config.php');

        $this->serial_number = $serial;
    }

    // ------------------------------------------------------------------------
    /**
     * Process data sent by postflight
     *
     * @param string data
     * @author miqviq, revamped by tuxudo
     **/
    function process($plist)
    {
        // Check if we have data
        if ( ! $plist){
            throw new Exception("Error Processing Request: No property list found", 1);
        }

        // If we didn't specify in the config that we like history then
        // we nuke any data we had with this computer's serial number
        if (! conf('usb_historical')) {
            $this->deleteWhere('serial_number=?', $this->serial_number);
        } else {

            // Set all USB devices to "0" for not connected, but only if we're keeping historical devices
            $sql = "UPDATE `usb` 
                    SET `connected` = '0'
                    WHERE `serial_number` = ? AND `name` <> 'T2Bus' AND `name` <> 'Internal Memory Card Reader'";
                    // Never set T2Bus and Internal Memory Card Reader as not connected
            $this->query($sql, array($this->serial_number));
        }

        // Delete internal devices if we don't want to keep those
        if (! conf('usb_internal')) {
            $this->deleteWhere('serial_number=? AND internal=?', array($this->serial_number, "1"));
        }

        // Timestamp added by the server
        $this->timestamp = time();

        $parser = new CFPropertyList();
        $parser->parse($plist, CFPropertyList::FORMAT_XML);
        $myList = $parser->toArray();

        // Process each device
        foreach ($myList as $device) {
            // Check if we have a name
            if( ! array_key_exists("name", $device)){
                continue;
            }

            // Skip Bus types USB31Bus, USB11Bus, etc.
            if(preg_match('/^USB(\d+)?Bus$/', $device['name']) || $device['name'] == "USB 2.0 Bus" || $device['name'] == "USB 3.0 Bus" || $device['name'] == "USB 3.1 Bus" || $device['name'] == "USB 3.5 Bus" || $device['name'] == "USB 4.0 Bus")
            {
                continue;
            }

            // Check for USB bus devices and simulated USB devices to exclude
            $excludeusb = array("OHCI Root Hub Simulation","UHCI Root Hub Simulation","EHCI Root Hub Simulation","RHCI Root Hub Simulation","XHCI Root Hub Simulation","XHCI Root Hub SS Simulation","XHCI Root Hub USB 2.0 Simulation");
            if (in_array($device['name'], $excludeusb)) {
                continue;
            }

            // Skip internal devices if value is FALSE
            if (! conf('usb_internal')) {
                if ($device['internal']){
                    continue;
                }
            }

            // Adjust names
            $device['name'] = str_replace(array('bluetooth_device','hub_device','composite_device','generic_device'), array('Bluetooth USB Host Controller','USB Hub','Composite Device','USB Device'), $device['name']);

            // Override Internal T/F based on name
            if (stripos($device['name'], 'Internal') !== false || stripos($device['name'], 'Built-in') !== false || stripos($device['name'], 'T2Bus') !== false || stripos($device['name'], 'IR Receiver') !== false || stripos($device['name'], 'Apple T2 Controller') !== false || stripos($device['name'], 'Ambient Light Sensor') !== false || stripos($device['name'], 'Touch Bar Display') !== false || stripos($device['name'], 'Touch Bar Backlight') !== false || stripos($device['name'], 'BRCM20702 Hub') !== false || stripos($device['name'], 'BRCM2046 Hub') !== false || stripos($device['name'], 'Apple T1 Controller') !== false || (stripos($device['name'], 'Bluetooth Controller') !== false && $device['manufacturer'] = "Apple, Inc.") || (stripos($device['name'], 'Bluetooth Controller') !== false && stripos($device['vendor_id'], 'Broadcom') !== false) || (stripos($device['name'], 'Bluetooth USB Host Controller') !== false && stripos($device['vendor_id'], 'Apple') !== false)) {

                $device['internal'] = 1;

                // Skip internal devices if value is FALSE
                if (! conf('usb_internal')) {
                    continue;
                }
            }

            // Adjust USB speeds
            if (array_key_exists("device_speed",$device)) {
                $device['device_speed'] = str_replace(array('low_speed','full_speed','high_speed','super_speed_plus_by_2','super_speed_plus','super_speed'), array('USB 1.0','USB 1.1','USB 2.0','USB 3.x','USB 3.x','USB 3.x'), $device['device_speed']);
            } else {
                $device['device_speed'] = 'USB 1.1';
            }

            // Make sure manufacturer is set
            $device['manufacturer'] = isset($device['manufacturer']) ? $device['manufacturer'] : '';

            // Make sure printer_id is set
            $device['printer_id'] = isset($device['printer_id']) ? $device['printer_id'] : '';

             // Map name to device type
            $device_types = array(
                'AV Adapter' => 'usb-c digital av multiport adapter|usb type-c digital av adapter|video adaptor|usb type-c vga multiport adapter|usb-c vga multiport adapter|multiport adapter|multiport pro',
                'Camera' => 'isight|camera|video|facetime|webcam|cybertrack|brio|meeting owl|logitech brio|usb capture hdmi',
                'USB Hub' => 'hub',
                'Keyboard' => 'keyboard|keykoard|usb kb',
                'IR Receiver' => 'ir receiver',
                'Bluetooth Controller' => 'bluetooth|bt-68 dongle|bt-88 dongle',
                'iPhone' => 'iphone',
                'iPad' => 'ipad',
                'iPod' => 'ipod',
                'Mouse' => 'mouse|ps2 orbit|trackpad|trackball',
                'Mass Storage' => 'card reader|os x install disk|superdrive|ultra fast media reader|usb to serial-ata bridge|superdrive|mass storage|superdrive|armoratd|flash disk|flash drive|u3 cruzer micro|usb disk|cruzer dial|usb storage',
                'Audio Device' => 'audio|sound|headset|microphone|akm|apc mini|yealink|at2020usb|cmteck|jabra|beats s|tesiraforte|scarlett|focusrite',
                'Display' => 'displaylink|display|monitor|touchscreen|billboard',
                'Composite Device' => 'composite device',
                'Network' => 'network|ethernet|modem|bcm|lan|ax88179a|rtl2832u',
                'UPS' => 'ups',
                'iBridge' => 'ibridge|apple t2 controller|t2bus|apple t1 controller|touch bar|touchbar',
                'Scanner' => 'scanner|epson perfection|scansnap',
                'Wacom Tablet' => 'wacom|ptz-|intuos|ctl-',
                'Interactive Board' => 'smartboard|activboard',
                'Wireless Mouse Keyboard' => 'usb receiver|wireless receiver|wireless desktop receiver|dell universal receiver|2.4g receiver|nano transceiver',
                'Ambient Light Sensor' => 'ambient light sensor',
                'Mac' => 'macbook|imac|mac mini|mac pro|mac studio|macintosh',
                'AirPods' => 'airpods',
                'AirPod Case' => 'airpod|charging case',
                'Apple Watch' => 'apple watch',
                'Apple MagSafe' => 'magsafe charger|magsafe charging',
                'Apple Mobile Device' => 'apple mobile device|apple tv remote',
                'Android Phone' => 'android'
            );

            // Set device type to be default of unknown
            $device['type'] = "unknown";

            // Set new device type based on device name
            $device_name = strtolower($device['name']);
            foreach($device_types as $type => $pattern){
                if (preg_match('/'.$pattern.'/', $device_name)){
                    $device['type'] = $type;
                    break;
                }
            }

            // Set that the device is currently connected
            $device['connected'] = 1;

            // Set device types based on other criteria
            if (stripos($device['manufacturer'], 'DisplayLink') !== false) {
                $device['type'] = 'Display'; // Set by manufacturer instead of name
            } else if ($device['printer_id'] !== '') {
                $device['type'] = 'Printer'; // Set type to printer if printer_id field is not blank
            }

            // Mass Storage / media sync:
            // Tip always forces type=Mass Storage when media=1, which mis-labels hubs,
            // keyboards, audio, etc. when system_profiler sets Removable Media incorrectly.
            // Prefer a name-mapped type; only use media to fill in unknown devices.
            if (array_key_exists('type', $device) && $device['type'] == 'Mass Storage') {
                $device['media'] = 1;
            } elseif (array_key_exists('media', $device) && $device['media'] == 1
                && (! array_key_exists('type', $device) || $device['type'] === '' || $device['type'] === 'unknown')) {
                $device['type'] = 'Mass Storage';
            }

            // Adjust Apple vendor ID
            if (array_key_exists('vendor_id',$device)) {
                if ($device['vendor_id'] == 'apple_vendor_id') {
                    $device['vendor_id'] = '0x05ac (Apple, Inc.)';
                }

                // Set manufacturer from vendor ID if it's blank or "Generic"
                $manufacturer = isset($device['manufacturer']) ? trim($device['manufacturer']) : '';
                $vendor_id = isset($device['vendor_id']) ? trim($device['vendor_id']) : '';
                
                if (($manufacturer == '' || strtolower($manufacturer) == 'generic') && $vendor_id != '') {
                    // First try to extract from vendor_id if it's in format "0x05ac (Apple Inc.)"
                    preg_match('/\((.*?)\)/s', $vendor_id, $manufactureroutput);
                    if (!empty($manufactureroutput[1])) {
                        $device['manufacturer'] = $this->clean_manufacturer_name($manufactureroutput[1]);
                    } else {
                        // If not in parentheses format, try to look up vendor ID
                        $vendorName = $this->lookup_vendor_id($vendor_id);
                        if ($vendorName) {
                            $device['manufacturer'] = $vendorName;
                        }
                    }
                }
            }

            // T2Bus is 0x05ac (Apple, Inc.)
            if ($device['name'] == "T2Bus"){
                $device['vendor_id'] = '0x05ac (Apple, Inc.)';
                $device['manufacturer'] = 'Apple';
            }

            // Lookup product name from vendor ID and product ID
            if (array_key_exists('vendor_id', $device) && array_key_exists('product_id', $device)) {
                $vendor_id = isset($device['vendor_id']) ? trim($device['vendor_id']) : '';
                $product_id = isset($device['product_id']) ? trim($device['product_id']) : '';
                
                if ($vendor_id != '' && $product_id != '') {
                    $productName = $this->lookup_product_id($vendor_id, $product_id);
                    if ($productName) {
                        // Add translated name with original product_id in parentheses
                        $device['product_id'] = $productName . ' (' . $product_id . ')';
                    }
                }
            }

            // Process each key
            foreach ($this->rs as $key => $value) {
                if(array_key_exists($key, $device))
                {
                    $this->rs[$key] = $device[$key];
                    // Clean manufacturer name to remove company suffixes
                    if ($key == 'manufacturer' && !empty($this->rs[$key])) {
                        $this->rs[$key] = $this->clean_manufacturer_name($this->rs[$key]);
                    }
                } else if ($key !== "serial_number" && $key !== "id" && $key !== "timestamp"){
                    $this->rs[$key] = null;
                }
            }

            // If we are to not keep historical data, do a selective delete
            if (conf('usb_historical')) {
                // Selectively delete display by matching different aspects of the USB device. Do NOT use USB device serial number

                // If we have a manufacturer, but no vendor ID
                if ($device['manufacturer'] !== null && $device['vendor_id'] == null){
                    $this->deleteWhere('serial_number=? AND name=? AND manufacturer=? AND device_speed=? AND media=?', array($this->serial_number, $this->name, $this->manufacturer, $this->device_speed, $this->media));
                }

                // If we have a vendor ID, but no manufacturer
                if ($device['manufacturer'] == null && $device['vendor_id'] !== null){
                    $this->deleteWhere('serial_number=? AND name=? AND vendor_id=? AND device_speed=? AND media=?', array($this->serial_number, $this->name, $this->vendor_id, $this->device_speed, $this->media));
                }

                // If we have a manufacturer and vendor ID
                if ($device['manufacturer'] !== null && $device['vendor_id'] !== null){
                    $this->deleteWhere('serial_number=? AND name=? AND manufacturer=? AND vendor_id=? AND device_speed=? AND media=?', array($this->serial_number, $this->name, $this->manufacturer, $this->vendor_id, $this->device_speed, $this->media));
                }

                // T2Bus is needs extra cleaning
                if ($device['name'] == "T2Bus"){
                    $this->deleteWhere('serial_number=? AND name=?', array($this->serial_number, $this->name));
                }

                // Clean up "generic_device"
                if ($device['name'] == "USB Device" && $device['device_speed'] == "USB 1.1"){
                    $this->deleteWhere('serial_number=? AND name=? AND device_speed=?', array($this->serial_number, "generic_device", $this->device_speed));
                }
            }

            // Save device
            $this->id = '';
            $this->save();
        }
    }

    // ------------------------------------------------------------------------
    /**
     * Remove common company suffixes from manufacturer names
     *
     * @param string name
     * @return string cleaned name
     * @author
     **/
    private function clean_manufacturer_name($name)
    {
        if (empty($name)) {
            return $name;
        }
        // Remove common company suffixes
        $cleaned = preg_replace('/\s+(Inc\.?|Corporation|Corp\.?|LLC|Ltd\.?|Limited|Co\.?)$/i', '', $name);
        return trim($cleaned);
    }

    // ------------------------------------------------------------------------
    /**
     * Lookup vendor name from vendor ID
     *
     * @param string vendor_id
     * @return string vendor name or empty string
     * @author
     **/
    private function lookup_vendor_id($vendor_id)
    {
        // Extract hex code from vendor_id (handle formats like "0x0bda" or "0x0bda (Realtek)")
        $hexCode = '';
        if (preg_match('/^(0x[0-9a-fA-F]{4})/i', $vendor_id, $matches)) {
            $hexCode = strtolower($matches[1]);
        } else {
            return '';
        }

        // USB Vendor ID lookup table
        // Common USB vendor IDs and their manufacturer names
        // Sources: USB-IF (https://www.usb.org/) and USB ID Repository
        $vendor_lookup = array(
            "0x05ac" => "Apple Inc.",
            "0x046d" => "Logitech, Inc.",
            "0x045e" => "Microsoft Corporation",
            "0x04f2" => "Chicony Electronics Co., Ltd.",
            "0x04e8" => "Samsung Electronics Co., Ltd.",
            "0x0bda" => "Realtek Semiconductor Corp.",
            "0x0781" => "SanDisk Corporation",
            "0x0951" => "Kingston Technology Company, Inc.",
            "0x0930" => "Toshiba Corporation",
            "0x04c5" => "Fujitsu Limited",
            "0x04e6" => "QLogic Corporation",
            "0x04f3" => "Elan Microelectronics Corp.",
            "0x04ca" => "Lite-On Technology Corp.",
            "0x058f" => "Alcor Micro, Corp.",
            "0x05e3" => "Genesys Logic, Inc.",
            "0x0bc2" => "Seagate Technology LLC",
            "0x0b97" => "Western Digital Technologies, Inc.",
            "0x0cf3" => "Atheros Communications, Inc.",
            "0x0d8c" => "C-Media Electronics, Inc.",
            "0x0e0f" => "VMware, Inc.",
            "0x1058" => "Western Digital Technologies, Inc.",
            "0x174c" => "ASMedia Technology Inc.",
            "0x2109" => "VIA Technologies, Inc.",
            "0x2516" => "Holtek Semiconductor, Inc.",
            "0x8086" => "Intel Corporation",
            "0x8087" => "Intel Corporation",
            "0x10de" => "NVIDIA Corporation",
            "0x1022" => "Advanced Micro Devices, Inc.",
            "0x14e4" => "Broadcom Corporation",
            "0x1d6b" => "Linux Foundation",
            "0x1a86" => "QinHeng Electronics",
            "0x1b1c" => "Corsair",
            "0x1c4f" => "SiGma Micro",
            "0x1e3d" => "Chipidea Microelectronics",
            "0x24ae" => "Corsair Components, Inc.",
            "0x413c" => "Dell Inc.",
            "0x5986" => "Acer, Inc."
        );

        $vendorName = isset($vendor_lookup[$hexCode]) ? $vendor_lookup[$hexCode] : '';
        
        // Remove common company suffixes
        return $this->clean_manufacturer_name($vendorName);
    }

    // ------------------------------------------------------------------------
    /**
     * Lookup product name from vendor ID and product ID
     *
     * @param string vendor_id
     * @param string product_id
     * @return string product name or empty string
     * @author
     **/
    private function lookup_product_id($vendor_id, $product_id)
    {
        // Extract hex codes from vendor_id and product_id
        $vendorHex = '';
        $productHex = '';
        
        if (preg_match('/^(0x[0-9a-fA-F]{4})/i', $vendor_id, $matches)) {
            $vendorHex = strtolower($matches[1]);
        }
        
        if (preg_match('/^(0x[0-9a-fA-F]{4})/i', $product_id, $matches)) {
            $productHex = strtolower($matches[1]);
        }
        
        if (!$vendorHex || !$productHex) {
            return '';
        }
        
        // USB Product ID lookup table (vendor:product combinations)
        // Sources: USB ID Repository (https://usb-ids.gowdy.us/), Device KB, The SZ Development
        $product_lookup = array(
            // Realtek Semiconductor Corp. (0x0bda)
            "0x0bda:0x0411" => "USB 3.0 Hub",
            "0x0bda:0x5411" => "RTS5411 USB 3.0 Hub",
            "0x0bda:0x8153" => "USB 3.0 Card Reader",
            "0x0bda:0x8152" => "USB 2.0 Card Reader",
            "0x0bda:0x8179" => "RTL8188EUS 802.11n Wireless Network Adapter",
            "0x0bda:0x8176" => "RTL8188CUS 802.11n WLAN Adapter",
            "0x0bda:0x8178" => "RTL8192CU 802.11n WLAN Adapter",
            "0x0bda:0x8187" => "RTL8187 Wireless Adapter",
            "0x0bda:0x8812" => "RTL8812AU 802.11ac WLAN Adapter",
            "0x0bda:0x0821" => "USB 2.0 Hub",
            "0x0bda:0x0823" => "USB 2.0 Hub",
            
            // Apple Inc. (0x05ac)
            "0x05ac:0x8286" => "Bluetooth USB Host Controller",
            "0x05ac:0x828d" => "Apple T2 Controller",
            "0x05ac:0x8290" => "Apple T1 Controller",
            "0x05ac:0x8406" => "IR Receiver",
            "0x05ac:0x0262" => "Built-in Keyboard",
            "0x05ac:0x0263" => "Built-in Trackpad",
            "0x05ac:0x030d" => "Magic Keyboard",
            "0x05ac:0x030e" => "Magic Mouse",
            "0x05ac:0x030f" => "Magic Trackpad",
            "0x05ac:0x0322" => "Magic Keyboard with Numeric Keypad",
            
            // Logitech, Inc. (0x046d)
            "0x046d:0xc077" => "USB Receiver",
            "0x046d:0xc52b" => "Unifying Receiver",
            "0x046d:0xc52f" => "Unifying Receiver",
            "0x046d:0xc531" => "Unifying Receiver",
            "0x046d:0xc539" => "Unifying Receiver",
            "0x046d:0xc53a" => "Unifying Receiver",
            "0x046d:0xc53c" => "Unifying Receiver",
            "0x046d:0xc548" => "Unifying Receiver",
            "0x046d:0x4082" => "USB Optical Mouse",
            
            // Microsoft Corporation (0x045e)
            "0x045e:0x07fd" => "Xbox 360 Controller",
            "0x045e:0x02ea" => "Xbox One Controller",
            "0x045e:0x02e0" => "Xbox Wireless Controller",
            "0x045e:0x00cb" => "Basic Optical Mouse",
            "0x045e:0x0745" => "Nano Transceiver",
            
            // Intel Corporation (0x8086)
            "0x8086:0x0a03" => "Thunderbolt 3 Bridge",
            "0x8086:0x0a2b" => "Thunderbolt 3 Bridge",
            "0x8086:0x15d2" => "Thunderbolt 3 Bridge",
            
            // Genesys Logic, Inc. (0x05e3)
            "0x05e3:0x0608" => "USB 2.0 Hub",
            "0x05e3:0x0610" => "USB 3.0 Hub",
            "0x05e3:0x0612" => "USB 3.1 Hub",
            "0x05e3:0x0625" => "USB 3.0 Hub",
            
            // ASMedia Technology Inc. (0x174c)
            "0x174c:0x2074" => "ASM1074 USB 3.0 Hub",
            "0x174c:0x3074" => "ASM3074 USB 3.1 Hub",
            
            // VIA Technologies, Inc. (0x2109)
            "0x2109:0x2811" => "USB 2.0 Hub",
            "0x2109:0x3431" => "USB 3.0 Hub",
            
            // SanDisk Corporation (0x0781)
            "0x0781:0x5583" => "Ultra USB 3.0",
            "0x0781:0x5591" => "Ultra Fit USB 3.0",
            "0x0781:0x5581" => "Cruzer USB 2.0",
            
            // Kingston Technology (0x0951)
            "0x0951:0x1666" => "DataTraveler USB 3.0",
            "0x0951:0x1665" => "DataTraveler USB 2.0",
            
            // Micron Technology, Inc. (0x0634)
            "0x0634:0x5605" => "USB Storage Device",
            
            // Shenzhen Jiangmeng Technology Co., Ltd. (0x3554)
            "0x3554:0xfc03" => "2.4G Receiver",
        );
        
        $lookupKey = $vendorHex . ':' . $productHex;
        return isset($product_lookup[$lookupKey]) ? $product_lookup[$lookupKey] : '';
    }
}
