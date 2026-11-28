#!/usr/local/munkireport/munkireport-python3

"""
USB device info for munkireport.
Will return all Mice, Keyboards, and Trackpads connected along with
manufacturer, name, if internal.

Version: 2 - SPUSBHostDataType fallback; product/location/parent hub fields
"""
VERSION = '2'

import subprocess
import os
import plistlib
import sys
import re

sys.path.insert(0, '/usr/local/munki')
sys.path.insert(0, '/usr/local/munkireport')

from munkilib import FoundationPlist

def get_usb_info():
    '''Uses system profiler to get usb info for this machine.
    Tries SPUSBDataType first (legacy), then SPUSBHostDataType (newer macOS).'''
    # Try legacy SPUSBDataType first
    cmd = ['/usr/sbin/system_profiler', 'SPUSBDataType', '-xml']
    proc = subprocess.Popen(cmd, shell=False, bufsize=-1,
                            stdin=subprocess.PIPE,
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    (output, unused_error) = proc.communicate()
    try:

        plist = plistlib.loads(output)
        # system_profiler xml is an array
        sp_dict = plist[0]
        items = sp_dict['_items']
        # If legacy returns empty, try new format
        if not items or len(items) == 0:
            return get_usb_host_info()
        return (items, 'legacy')
    except Exception:
        # If legacy fails, try new format
        return get_usb_host_info()

def get_usb_host_info():
    '''Uses SPUSBHostDataType for newer macOS versions.'''
    cmd = ['/usr/sbin/system_profiler', 'SPUSBHostDataType', '-xml']
    proc = subprocess.Popen(cmd, shell=False, bufsize=-1,
                            stdin=subprocess.PIPE,
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    (output, unused_error) = proc.communicate()
    try:

        plist = plistlib.loads(output)
        # system_profiler xml is an array
        sp_dict = plist[0]
        items = sp_dict['_items']
        return (items, 'host')
    except Exception:
        return ([], 'host')

def convert_link_speed_to_legacy_format(link_speed):
    '''Convert SPUSBHostDataType link speed format to legacy format'''
    # Map link speeds to legacy format
    speed_map = {
        '1.5 Mb/s': 'low_speed',
        '12 Mb/s': 'full_speed',
        '480 Mb/s': 'high_speed',
        '5 Gb/s': 'super_speed',
        '10 Gb/s': 'super_speed_plus',
        '20 Gb/s': 'super_speed_plus_by_2'
    }
    # Try exact match first
    if link_speed in speed_map:
        return speed_map[link_speed]
    # Try to match by pattern
    for pattern, legacy in speed_map.items():
        if pattern in link_speed:
            return legacy
    # Default fallback
    return 'high_speed'

def parse_power_allocation(power_str):
    '''Parse power allocation string like "4.48 W (896 mA)" to extract mA value'''
    if not power_str:
        return None
    # Extract mA value from string like "4.48 W (896 mA)"
    match = re.search(r'\((\d+)\s*mA\)', power_str)
    if match:
        return int(match.group(1))
    return None

def flatten_usb_info_legacy(array, localization):
    '''Un-nest USB devices (legacy SPUSBDataType), return array with objects with relevant keys'''
    out = []
    for obj in array:
        device = {'name': '', 'internal': 0, 'media': 0}
        for item in obj:
            if item == '_items':
                out = out + flatten_usb_info_legacy(obj['_items'], localization)
            elif item == '_name':
                device['name'] = obj[item]
            elif item == 'vendor_id' or item == 'b_vendor_id':
                device['vendor_id'] = obj[item]
            elif item == 'manufacturer' or item == 'f_manufacturer':
                device['manufacturer'] = obj[item]
            elif item == 'device_speed' or item == 'e_device_speed':
                device['device_speed'] = obj[item]
                device['device_speed_bps'] = localization.get(obj[item], '').strip() if obj[item] in localization else ''
            elif item == 'bus_power' or item == 'h_bus_power':
                device['bus_power'] = obj[item]
            elif item == 'bus_power_used' or item == 'j_bus_power_used':
                device['bus_power_used'] = obj[item]
            elif item == 'extra_current_used' or item == 'k_extra_current_used':
                device['extra_current_used'] = obj[item]
            elif item == 'serial_num' or item == 'd_serial_num':
                device['usb_serial_number'] = obj[item]
            elif item == '1284DeviceID' or item == 'm_1284DeviceID':
                device['printer_id'] = obj[item]
            elif item == 'Built-in_Device' and obj[item] == 'Yes':
                device['internal'] = 1
            elif item == 'Media' or item == 'removable_media' :
                device['media'] = 1
        out.append(device)
    return out

def flatten_usb_info_host(array, localization, parent_device=None, parent_location_id=None):
    '''Un-nest USB devices (SPUSBHostDataType), return array with objects with relevant keys'''
    out = []
    for obj in array:
        device = {'name': '', 'internal': 0, 'media': 0}
        current_name = None
        current_location_id = None
        
        # First, get the name and location_id BEFORE processing _items
        # This ensures we have the parent's location_id when processing children
        if '_name' in obj:
            device['name'] = obj['_name']
            current_name = obj['_name']
        
        # Get location_id early so we can pass it to children
        if 'USBKeyLocationID' in obj:
            device['location_id'] = obj['USBKeyLocationID']
            current_location_id = obj['USBKeyLocationID']
        
        # Process all other keys
        for item in obj:
            if item == '_items':
                # Process children with current device as parent (preserve actual hierarchy from system_profiler)
                # The current device is the parent of all items in _items
                # Pass both name and location_id for proper identification
                out = out + flatten_usb_info_host(obj['_items'], localization, device.get('name'), current_location_id)
            elif item == '_name':
                # Already processed above
                pass
            elif item == 'USBKeyLocationID':
                # Already processed above
                pass
            elif item == 'USBDeviceKeyVendorID':
                device['vendor_id'] = obj[item]
            elif item == 'USBDeviceKeyVendorName':
                device['manufacturer'] = obj[item]
            elif item == 'USBDeviceKeyLinkSpeed':
                # Convert to legacy format for compatibility
                legacy_speed = convert_link_speed_to_legacy_format(obj[item])
                device['device_speed'] = legacy_speed
                # Use the original link speed as device_speed_bps
                device['device_speed_bps'] = obj[item].strip()
            elif item == 'USBDeviceKeyPowerAllocation':
                # Parse power allocation string
                power_mA = parse_power_allocation(obj[item])
                if power_mA is not None:
                    device['bus_power'] = power_mA
            elif item == 'USBDeviceKeySerialNumber':
                # Skip "Not Provided" serial numbers
                if obj[item] and obj[item] != 'Not Provided':
                    device['usb_serial_number'] = obj[item]
            elif item == 'USBKeyHardwareType':
                # Map to internal flag
                if obj[item] == 'Built-in':
                    device['internal'] = 1
                elif obj[item] == 'Removable':
                    device['media'] = 1
            elif item == 'USBDeviceKeyProductID':
                device['product_id'] = obj[item]
            elif item == 'USBDeviceKeyProductVersion':
                device['product_version'] = obj[item]
        
        # Store parent device information (preserve actual hierarchy from system_profiler)
        # Always store parent info if we have it (even if parent is a USB bus)
        # This preserves the correct topology
        if parent_device:
            # If parent is a USB bus, we still track it but don't show the name
            # Otherwise, store the parent name for display
            if not re.match(r'^USB\s+[\d\.]+\s+Bus$', parent_device):
                device['parent_hub'] = parent_device
            # Always store parent's location_id for unique identification (even if parent is USB bus)
            if parent_location_id:
                device['parent_location_id'] = parent_location_id
        
        # Only append actual devices (skip bus controllers and empty names)
        # Skip entries that are just USB buses (like "USB 3.1 Bus", "USB 2.0 Bus", etc.)
        if device['name'] and not re.match(r'^USB\s+[\d\.]+\s+Bus$', device['name']):
            out.append(device)
    return out
    

def main():
    """Main"""

    # Get results
    info_result = get_usb_info()
    
    # Handle both tuple (new format) and list (legacy format) returns
    if isinstance(info_result, tuple):
        info, data_type = info_result
    else:
        info = info_result
        data_type = 'legacy'

    # Read in English localizations from SystemProfiler
    if os.path.isfile('/System/Library/SystemProfiler/SPUSBReporter.spreporter/Contents/Resources/en.lproj/Localizable.strings'):
        localization = FoundationPlist.readPlist('/System/Library/SystemProfiler/SPUSBReporter.spreporter/Contents/Resources/en.lproj/Localizable.strings')
    elif os.path.isfile('/System/Library/SystemProfiler/SPUSBReporter.spreporter/Contents/Resources/English.lproj/Localizable.strings'):
        localization = FoundationPlist.readPlist('/System/Library/SystemProfiler/SPUSBReporter.spreporter/Contents/Resources/English.lproj/Localizable.strings')
    elif os.path.isfile('/System/Library/SystemProfiler/SPUSBReporter.spreporter/Contents/Resources/Localizable.loctable'):
        localization_dict = FoundationPlist.readPlist('/System/Library/SystemProfiler/SPUSBReporter.spreporter/Contents/Resources/Localizable.loctable')
        if "en" in localization_dict:
            localization = localization_dict["en"]
        elif "English" in localization_dict:
            localization = localization_dict["English"]
        else:
            localization = {}
    else:
        localization = {}

    # Use appropriate flatten function based on data type
    if data_type == 'host':
        result = flatten_usb_info_host(info, localization, None, None)
    else:
        result = flatten_usb_info_legacy(info, localization)

    # Write usb results to cache

    cachedir = '%s/cache' % os.path.dirname(os.path.realpath(__file__))
    output_plist = os.path.join(cachedir, 'usbinfo.plist')
    with open(output_plist, 'wb') as fp:
        plistlib.dump(result, fp, fmt=plistlib.FMT_XML)

if __name__ == "__main__":
    main()
