<div id="usb-tab"></div>

<div id="lister" style="font-size: large; float: right;">
    <a href="/show/listing/usb/usb" title="List">
        <i class="btn btn-default tab-btn fa fa-list-alt"></i>
    </a>
</div>
<div id="report_btn" style="font-size: large; float: right;">
    <a href="/show/report/usb/peripheral" title="Report">
        <i class="btn btn-default tab-btn fa fa-bar-chart-o"></i>
    </a>
</div>
<h2><i class="fa fa-usb"></i> <span data-i18n="usb.clienttab"></span></h2>
<div style="clear: both"></div>

<!-- Sub-tabs for Online and Offline USB Devices -->
<div id="usb-tab-content">
    <style>
        /* Prevent text selection cursor on tabs */
        .nav-tabs > li > a {
            cursor: pointer;
            user-select: none;
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
        }
    </style>
    <ul class="nav nav-tabs">
        <li class="active">
            <a data-toggle="tab" data-target="#usb-online-subtab" title="View currently connected USB devices"><span data-i18n="usb.online"></span></a>
        </li>
        <li>
            <a data-toggle="tab" data-target="#usb-offline-subtab" title="View previously connected USB devices"><span data-i18n="usb.offline"></span></a>
        </li>
    </ul>
    <div class="tab-content" style="margin-top: 15px;">
        <div id="usb-online-subtab" class="tab-pane fade in active">
            <div id="usb-msg-online" data-i18n="listing.loading" class="col-lg-12 text-center"></div>
        </div>
        <div id="usb-offline-subtab" class="tab-pane fade">
            <div id="usb-msg-offline" data-i18n="listing.loading" class="col-lg-12 text-center"></div>
        </div>
    </div>
</div>

<script>
$(document).on('appReady', function(){
    // Handle sub-tab clicks
    $('#usb-tab-content .nav-tabs a').on('click', function (e) {
        e.preventDefault();
        $(this).tab('show');
        // Ensure the hash is set to the usb tab
        history.pushState(null, null, '#tab_usb-tab');
    });

    $.getJSON(appUrl + '/module/usb/get_data/' + serialNumber, function(data){

         // Check if we have data
        if( data == "" || ! data || data.length == 0 || data.length == "0"){
            $('#usb-msg-online').text(i18n.t('usb.nousb'));
            $('#usb-msg-offline').text(i18n.t('usb.nousb'));
        } else {

            // Hide loading messages
            $('#usb-msg-online').text('');
            $('#usb-msg-offline').text('');
            $('#usb-count-view').removeClass('hide');

            // Separate devices into online and offline
            var onlineDevices = [];
            var offlineDevices = [];

            $.each(data, function(i,d){
                if(d.connected == 1){
                    onlineDevices.push(d);
                } else {
                    offlineDevices.push(d);
                }
            });

            // Set count of online USB devices only
            $('#usb-cnt').text(onlineDevices.length);

            // Function to build hierarchical structure based on actual parent-child relationships
            // Uses location_id as unique identifier (device names can be duplicated)
            function buildHierarchy(devices){
                var deviceMap = {}; // Map location_id to device objects with children
                var rootDevices = [];
                
                // First pass: create map of all devices by location_id (unique identifier)
                // Also track devices without location_id separately
                var devicesWithoutLocationId = [];
                $.each(devices, function(i, d){
                    if (d.location_id) {
                        deviceMap[d.location_id] = {device: d, children: []};
                    } else {
                        // Device without location_id - add to separate list
                        devicesWithoutLocationId.push(d);
                    }
                });
                
                // Second pass: build parent-child relationships based on parent_location_id
                // Track which devices have been assigned as children to avoid duplicates
                var assignedAsChildren = {};
                $.each(devices, function(i, d){
                    // Only process devices with location_id for hierarchy building
                    if (d.location_id) {
                        if (d.parent_location_id && d.parent_location_id !== '' && deviceMap[d.parent_location_id]) {
                            // This device has a parent that's in our device list, add it to parent's children
                            deviceMap[d.parent_location_id].children.push(d);
                            assignedAsChildren[d.location_id] = true;
                        }
                    }
                });
                
                // Third pass: identify root devices (those not assigned as children)
                $.each(devices, function(i, d){
                    if (d.location_id && !assignedAsChildren[d.location_id]) {
                        // This device was not assigned as a child, so it's a root device
                        rootDevices.push(d);
                    }
                });
                
                // Build ordered list: devices with children first (preserving hierarchy), then root devices
                var result = [];
                var processed = {};
                
                // Function to add root device and mark all its descendants as processed
                // Only root devices go in result - children are in parent's children array
                function addRootDeviceAndMarkDescendants(locationId) {
                    // Check if already processed or doesn't exist
                    if (!locationId || processed[locationId] || !deviceMap[locationId]) {
                        return;
                    }
                    // Mark as processed
                    processed[locationId] = true;
                    var deviceData = deviceMap[locationId];
                    
                    // Add this root device to result (children are already in deviceData.children array)
                    result.push(deviceData);
                    
                    // Mark all descendants as processed so they won't be added as separate root devices
                    // Children will be rendered when we render the parent, not as separate items
                    function markDescendants(locId) {
                        var data = deviceMap[locId];
                        if (data && data.children) {
                            $.each(data.children, function(i, child){
                                if (child.location_id && !processed[child.location_id]) {
                                    processed[child.location_id] = true;
                                    // Recursively mark children's children
                                    markDescendants(child.location_id);
                                }
                            });
                        }
                    }
                    markDescendants(locationId);
                }
                
                // Process root devices first (they will pull in their children)
                // Only process devices that haven't been processed yet
                $.each(rootDevices, function(i, rootDevice){
                    if (rootDevice.location_id && !processed[rootDevice.location_id]) {
                        addRootDeviceAndMarkDescendants(rootDevice.location_id);
                    }
                });
                
                // Add devices without location_id at the end (they can't be in hierarchy)
                $.each(devicesWithoutLocationId, function(i, d){
                    result.push({device: d, children: []});
                });
                
                return result;
            }

            // Function to generate device HTML
            function generateDeviceHTML(d, indentLevel){
                if (indentLevel === undefined) indentLevel = 0;
                var indentStyle = indentLevel > 0 ? 'margin-left: ' + (indentLevel * 30) + 'px;' : '';
                var rows = '';
                for (var prop in d){
                    if ((d[prop] == null || prop == 'name') && d[prop] !== 0){
                        // Skip blank data and name property
                        continue;
                    }
                    else if(prop == 'usb_serial_number' && d[prop] == ''){
                       // Do nothing for a blank device serial number
                    }
                    else if(prop == 'connected' && d[prop] == 1){
                       // Connected is real status: green / red
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td><span class="label label-success">'+i18n.t('yes')+'</span></td></tr>';
                    }
                    else if(prop == 'connected' && d[prop] == 0){
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td><span class="label label-danger">'+i18n.t('no')+'</span></td></tr>';
                    }
                    else if(prop == 'internal' && d[prop] == 1){
                       // Category, not severity — match listing Internal/External wording
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td><span class="label label-info">'+i18n.t('internal')+'</span></td></tr>';
                    }
                    else if(prop == 'internal' && d[prop] == 0){
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td><span class="label label-default">'+i18n.t('external')+'</span></td></tr>';
                    }
                    else if(prop == 'media' && d[prop] == 1){
                       // Removable media is categorical, not good/bad
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td><span class="label label-info">'+i18n.t('yes')+'</span></td></tr>';
                    }
                    else if(prop == 'media' && d[prop] == 0){
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td><span class="label label-default">'+i18n.t('no')+'</span></td></tr>';
                    }
                    else if(prop == 'timestamp' && d[prop] > 0){
                       var date = new Date(d[prop] * 1000);
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td><span title="'+date+'">'+moment(date).fromNow()+'</td></tr>';
                    }
                    else if(prop == 'location_id' && d[prop]){
                       // Format Location ID to human-readable format
                       var locationId = d[prop].trim();
                       var hexMatch = locationId.match(/^0x([0-9a-fA-F]{8})$/);
                       var displayValue = locationId;
                       if (hexMatch) {
                           var hexValue = parseInt(hexMatch[1], 16);
                           // Extract bytes
                           var byte3 = (hexValue >> 24) & 0xFF;
                           var byte2 = (hexValue >> 16) & 0xFF;
                           var byte1 = (hexValue >> 8) & 0xFF;
                           var byte0 = hexValue & 0xFF;
                           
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
                           
                           displayValue = 'USB ' + usbNumber;
                           
                           if (!isDirectConnection && portNumber > 0) {
                               // Device connected through hub
                               displayValue += ', Hub Port ' + portNumber;
                           }
                           // If direct connection, just show USB number
                           
                           displayValue += ' <span style="color: #999; font-size: 0.9em;">(' + locationId + ')</span>';
                       }
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td>'+displayValue+'</td></tr>';
                    }
                    else if(prop == 'parent_hub' && d[prop]){
                       // Show parent hub separately if not already shown in location_id
                       rows = rows + '<tr><th>'+i18n.t('usb.parent_hub')+'</th><td>'+d[prop]+'</td></tr>';
                    }
                    else if(prop == 'bus_power' && d[prop] > 0){
                       // Format power allocation: W = mA/200
                       var power_mA = parseInt(d[prop]);
                       var power_W = (power_mA / 200).toFixed(2);
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td>'+power_W+' W ('+power_mA+' mA)</td></tr>';
                    }
                    else if(prop == 'product_id' && d[prop]){
                       // Format Product ID - show translated name if available
                       var productId = d[prop].trim();
                       var match = productId.match(/^(.+?)\s*\(([0-9a-fA-Fx]+)\)$/i);
                       var displayValue = productId;
                       if (match) {
                           // Has translation: "Product Name (0x0411)"
                           var productName = match[1].trim();
                           var hexId = match[2].trim();
                           displayValue = productName + ' <span style="color: #999; font-size: 0.9em;">(' + hexId + ')</span>';
                       }
                       rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td>'+displayValue+'</td></tr>';
                    }
                    else if(prop == 'parent_location_id'){
                       // Skip parent_location_id - it's an internal field for hierarchy building
                    }
                    else {
                        rows = rows + '<tr><th>'+i18n.t('usb.'+prop)+'</th><td>'+d[prop]+'</td></tr>';
                    }
                }
                return '<div style="' + indentStyle + '">' +
                       '<h4><i class="fa fa-usb"></i> '+d.name+'</h4>' +
                       '<div style="max-width:500px;" class="table-responsive">' +
                       '<table class="table table-striped table-condensed">' +
                       '<tbody>' + rows + '</tbody>' +
                       '</table></div></div>';
            }

            // Function to render hierarchical structure as HTML (single DOM write)
            function renderHierarchyHtml(hierarchy){
                var htmlParts = [];
                $.each(hierarchy, function(i, item){
                    var device = item.device;
                    var children = item.children;
                    
                    // Render the device
                    htmlParts.push(generateDeviceHTML(device, 0));
                    
                    // Render children with indentation
                    if (children && children.length > 0) {
                        $.each(children, function(j, child){
                            htmlParts.push(generateDeviceHTML(child, 1));
                        });
                    }
                });
                return htmlParts.join('');
            }

            // Build and populate online devices hierarchically
            if(onlineDevices.length > 0){
                var onlineHierarchy = buildHierarchy(onlineDevices);
                $('#usb-online-subtab').append(renderHierarchyHtml(onlineHierarchy));
            } else {
                $('#usb-msg-online').text(i18n.t('usb.no_online'));
            }

            // Build and populate offline devices hierarchically
            if(offlineDevices.length > 0){
                var offlineHierarchy = buildHierarchy(offlineDevices);
                $('#usb-offline-subtab').append(renderHierarchyHtml(offlineHierarchy));
            } else {
                $('#usb-msg-offline').text(i18n.t('usb.no_offline'));
            }
        }
    });
});
</script>
