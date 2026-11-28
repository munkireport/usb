var format_usb_internal = function(colNumber, row){
    var col = $('td:eq('+colNumber+')', row),
        colvar = col.text();
    colvar = colvar == '1' ? i18n.t('internal') :
    colvar = (colvar == '0' ? i18n.t('external') : colvar)
    col.text(colvar)
}

var format_usb_yes_no = function(colNumber, row){
    var col = $('td:eq('+colNumber+')', row),
        colvar = col.text();
    if(colvar == '1') {
        col.html('<span class="label label-success">'+i18n.t('yes')+'</span>');
    } else if(colvar == '0') {
        col.html('<span class="label label-danger">'+i18n.t('no')+'</span>');
    } else {
        col.text(colvar);
    }
}

// Format USB Location ID - decode hex to human-readable format
// Format: USB [bus+1], Hub Port [port] for devices connected through hubs
// Format: USB [bus+1] for directly connected devices
// Format USB power allocation - convert mA to W (W = mA/200)
var format_usb_power = function(colNumber, row){
    var col = $('td:eq('+colNumber+')', row),
        power_mA = parseInt(col.text().trim());
    
    if (power_mA > 0) {
        var power_W = (power_mA / 200).toFixed(2);
        col.html(power_W + ' W <span style="color: #999; font-size: 0.9em;">(' + power_mA + ' mA)</span>');
    } else {
        col.text('');
    }
}

// Format USB Product ID - show translated name if available
var format_usb_product_id = function(colNumber, row){
    var col = $('td:eq('+colNumber+')', row),
        productId = col.text().trim();
    
    // Check if it's already formatted (contains translated name in parentheses)
    // Format: "Product Name (0x0411)" or just "0x0411"
    var match = productId.match(/^(.+?)\s*\(([0-9a-fA-Fx]+)\)$/i);
    if (match) {
        // Already has translation, just ensure proper formatting
        var productName = match[1].trim();
        var hexId = match[2].trim();
        col.html(productName + ' <span style="color: #999; font-size: 0.9em;">(' + hexId + ')</span>');
    } else if (productId) {
        // Just hex ID, keep as is
        col.text(productId);
    }
}

var format_usb_location_id = function(colNumber, row){
    var col = $('td:eq('+colNumber+')', row),
        locationId = col.text().trim();
    
    // Check if it's a hex format
    var hexMatch = locationId.match(/^0x([0-9a-fA-F]{8})$/);
    if (hexMatch) {
        var hexValue = parseInt(hexMatch[1], 16);
        
        // Extract bytes
        var byte3 = (hexValue >> 24) & 0xFF;  // High byte
        var byte2 = (hexValue >> 16) & 0xFF;  // Middle-high (port)
        var byte1 = (hexValue >> 8) & 0xFF;   // Middle-low
        var byte0 = hexValue & 0xFF;          // Low byte
        
        // Determine USB number
        // Pattern: byte3=0 → USB 1, byte3=1 → USB 3, byte3=3 → USB 4
        var usbNumber;
        if (byte3 === 0x00) {
            usbNumber = 1; // Bus 0 → USB 1
        } else if (byte3 === 0x01) {
            usbNumber = 3; // Bus 1 → USB 3 (special case)
        } else if (byte3 === 0x02) {
            usbNumber = 3; // Bus 2 → USB 3
        } else if (byte3 === 0x03) {
            usbNumber = 4; // Bus 3 → USB 4
        } else {
            usbNumber = byte3 + 1; // Default: bus number + 1
        }
        
        // Check if device is directly connected (no port bytes set) or through hub
        var isDirectConnection = (byte2 === 0 && byte1 === 0 && byte0 === 0);
        var portNumber = byte2; // Use middle-high byte as port number
        
        var displayValue = 'USB ' + usbNumber;
        
        if (!isDirectConnection && portNumber > 0) {
            // Device connected through hub
            displayValue += ', Hub Port ' + portNumber;
        }
        // If direct connection, just show USB number
        
        displayValue += ' <span style="color: #999; font-size: 0.9em;">(' + locationId + ')</span>';
        
        col.html(displayValue);
    } else {
        // Not hex format, keep as is
        col.text(locationId);
    }
}