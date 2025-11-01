<?php
/*
Plugin Name: QR Code Generator
Plugin URI: https://github.com/yourname/yourls-qr-code
Description: Generates QR codes for shortened URLs with logo overlay support
Version: 1.5
Author: Your Name
Author URI: https://yoursite.com
*/

// No direct call
if( !defined( 'YOURLS_ABSPATH' ) ) die();

// Add QR code link to the admin interface
yourls_add_filter( 'action_links', 'qrcode_action_link' );
function qrcode_action_link( $actions, $keyword, $url, $ip, $clicks, $timestamp ) {
    $qr_link = yourls_admin_url( 'plugins.php?page=qrcode&keyword=' . $keyword );
    $actions .= ' | <a href="' . $qr_link . '" title="Generate QR Code">QR</a>';
    return $actions;
}

// Add inline QR code preview in admin table
yourls_add_action( 'html_head', 'qrcode_add_inline_scripts' );
function qrcode_add_inline_scripts() {
    // Only load on admin index page
    if( !yourls_is_admin() || basename( $_SERVER['SCRIPT_NAME'] ) != 'index.php' ) {
        return;
    }
    
    $logo_url = qrcode_get_logo_url();
    ?>
    <style>
        .qrcode-preview {
            display: inline-block;
            margin-left: 10px;
            vertical-align: middle;
            cursor: pointer;
            position: relative;
        }
        .qrcode-preview canvas {
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .qrcode-popup {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            z-index: 10000;
            max-width: 90%;
            max-height: 90%;
        }
        .qrcode-popup.active {
            display: block;
        }
        .qrcode-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 9999;
        }
        .qrcode-overlay.active {
            display: block;
        }
        .qrcode-popup-close {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #f44336;
            color: white;
            border: none;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            cursor: pointer;
            font-size: 18px;
            line-height: 1;
        }
        .qrcode-popup-download {
            margin-top: 15px;
            padding: 10px 20px;
            background: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const qrcodeLogoUrl = "<?php echo addslashes( $logo_url ); ?>";
        
        function generateInlineQR(keyword, shortUrl, containerId, size) {
            const container = document.getElementById(containerId);
            if (!container) return;
            
            container.innerHTML = '';
            
            const qr = new QRCode(container, {
                text: shortUrl,
                width: size,
                height: size,
                colorDark: "#000000",
                colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.H
            });
            
            // Hide the img element
            setTimeout(() => {
                const img = container.querySelector('img');
                if (img) img.style.display = 'none';
                
                // Add logo if configured
                if (qrcodeLogoUrl && qrcodeLogoUrl.length > 0) {
                    addLogoToInlineQR(container, size);
                }
            }, 100);
        }
        
        function addLogoToInlineQR(container, qrSize) {
            const canvas = container.querySelector('canvas');
            if (!canvas) return;
            
            const tempCanvas = document.createElement('canvas');
            const tempCtx = tempCanvas.getContext('2d');
            const logo = new Image();
            logo.crossOrigin = "anonymous";
            
            logo.onload = function() {
                try {
                    tempCanvas.width = logo.width;
                    tempCanvas.height = logo.height;
                    tempCtx.drawImage(logo, 0, 0);
                    const dataURL = tempCanvas.toDataURL('image/png');
                    
                    const finalLogo = new Image();
                    finalLogo.onload = function() {
                        const logoSize = qrSize * 0.3;
                        const x = (qrSize - logoSize) / 2;
                        const y = (qrSize - logoSize) / 2;
                        
                        const ctx = canvas.getContext('2d');
                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(x - 5, y - 5, logoSize + 10, logoSize + 10);
                        ctx.drawImage(finalLogo, x, y, logoSize, logoSize);
                    };
                    finalLogo.src = dataURL;
                } catch(e) {
                    console.error('Error adding logo to inline QR:', e);
                }
            };
            
            logo.onerror = function() {
                console.error('Failed to load logo for inline QR');
            };
            
            logo.src = qrcodeLogoUrl;
        }
        
        function showQRPopup(keyword, shortUrl) {
            const overlay = document.getElementById('qrcode-overlay');
            const popup = document.getElementById('qrcode-popup');
            const popupContainer = document.getElementById('qrcode-popup-content');
            
            overlay.classList.add('active');
            popup.classList.add('active');
            
            generateInlineQR(keyword, shortUrl, 'qrcode-popup-content', 400);
            
            // Set download button
            const downloadBtn = document.getElementById('qrcode-popup-download-btn');
            downloadBtn.onclick = function() {
                const canvas = popupContainer.querySelector('canvas');
                if (canvas) {
                    const url = canvas.toDataURL('image/png');
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = 'qrcode-' + keyword + '.png';
                    a.click();
                }
            };
        }
        
        function closeQRPopup() {
            document.getElementById('qrcode-overlay').classList.remove('active');
            document.getElementById('qrcode-popup').classList.remove('active');
        }
        
        // Initialize QR codes after page load
        document.addEventListener('DOMContentLoaded', function() {
            // Add overlay and popup to page
            const overlay = document.createElement('div');
            overlay.id = 'qrcode-overlay';
            overlay.className = 'qrcode-overlay';
            overlay.onclick = closeQRPopup;
            document.body.appendChild(overlay);
            
            const popup = document.createElement('div');
            popup.id = 'qrcode-popup';
            popup.className = 'qrcode-popup';
            popup.innerHTML = '<button class="qrcode-popup-close" onclick="closeQRPopup()">×</button>' +
                             '<h3 style="margin-top:0;">QR Code</h3>' +
                             '<div id="qrcode-popup-content" style="text-align:center;"></div>' +
                             '<button id="qrcode-popup-download-btn" class="qrcode-popup-download">Download QR Code</button>';
            document.body.appendChild(popup);
            
            // Generate QR codes for all existing URLs
            document.querySelectorAll('tr[id^="id-"]').forEach(function(row) {
                const keyword = row.id.replace('id-', '');
                const urlCell = row.querySelector('td.url small a');
                if (urlCell) {
                    const shortUrl = urlCell.href;
                    const containerId = 'qr-' + keyword;
                    
                    // Add QR preview span
                    const qrSpan = document.createElement('span');
                    qrSpan.className = 'qrcode-preview';
                    qrSpan.id = containerId;
                    qrSpan.title = 'Click to enlarge';
                    qrSpan.onclick = function() {
                        showQRPopup(keyword, shortUrl);
                    };
                    
                    urlCell.parentNode.appendChild(qrSpan);
                    
                    // Generate small QR code
                    generateInlineQR(keyword, shortUrl, containerId, 60);
                }
            });
        });
    </script>
    <?php
}

// Add admin page
yourls_add_action( 'plugins_loaded', 'qrcode_add_page' );
function qrcode_add_page() {
    yourls_register_plugin_page( 'qrcode', 'QR Code Generator', 'qrcode_do_page' );
    
    // Add settings page
    yourls_register_plugin_page( 'qrcode_settings', 'QR Code Settings', 'qrcode_settings_page' );
}

// Get logo URL
function qrcode_get_logo_url() {
    global $ydb;
    $table = YOURLS_DB_TABLE_OPTIONS;
    $option_name = 'qrcode_logo_url';
    
    try {
        $query = "SELECT option_value FROM `$table` WHERE option_name = :option_name LIMIT 1";
        $bindings = array( 'option_name' => $option_name );
        
        $result = $ydb->fetchOne( $query, $bindings );
        
        // Handle if result is an array (get first value)
        if( is_array( $result ) ) {
            $result = reset( $result );
        }
        
        return $result ? $result : '';
    } catch( Exception $e ) {
        error_log( 'QR Code Plugin - Get Error: ' . $e->getMessage() );
        return '';
    }
}

// Save logo URL
function qrcode_save_logo_url( $url ) {
    global $ydb;
    $table = YOURLS_DB_TABLE_OPTIONS;
    $option_name = 'qrcode_logo_url';
    
    try {
        // Delete existing first
        $delete_query = "DELETE FROM `$table` WHERE option_name = :option_name";
        $delete_bindings = array( 'option_name' => $option_name );
        $ydb->fetchAffected( $delete_query, $delete_bindings );
        
        // Insert new value if not empty
        if( !empty( $url ) ) {
            $insert_query = "INSERT INTO `$table` (option_name, option_value) VALUES (:option_name, :option_value)";
            $insert_bindings = array( 'option_name' => $option_name, 'option_value' => $url );
            $ydb->fetchAffected( $insert_query, $insert_bindings );
        }
        
        return true;
    } catch( Exception $e ) {
        error_log( 'QR Code Plugin - Save Error: ' . $e->getMessage() );
        return false;
    }
}

// Handle logo URL save
yourls_add_action( 'admin_init', 'qrcode_handle_settings' );
function qrcode_handle_settings() {
    if( isset( $_POST['qrcode_save_settings'] ) && isset( $_POST['qrcode_logo_url'] ) ) {
        
        $logo_url = trim( $_POST['qrcode_logo_url'] );
        
        // Save it
        $saved = qrcode_save_logo_url( $logo_url );
        
        if( !empty( $logo_url ) ) {
            if( filter_var( $logo_url, FILTER_VALIDATE_URL ) ) {
                $message = 'Logo URL saved successfully: ' . $logo_url;
            } else {
                $message = 'URL saved but may be invalid: ' . $logo_url;
            }
        } else {
            $message = 'Logo URL cleared.';
        }
        
        // Redirect with message
        $redirect_url = yourls_admin_url( 'plugins.php?page=qrcode_settings&saved=1&message=' . urlencode( $message ) );
        yourls_redirect( $redirect_url );
        exit;
    }
}

// Settings page
function qrcode_settings_page() {
    $logo_url = qrcode_get_logo_url();
    $message = isset( $_GET['message'] ) ? $_GET['message'] : '';
    
    // Debug output
    echo '<div style="padding: 10px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; margin-bottom: 15px;">';
    echo '<strong>Debug Info:</strong><br>';
    echo 'Logo URL from database: ' . htmlspecialchars( $logo_url ) . '<br>';
    echo 'POST data present: ' . ( isset( $_POST['qrcode_save_settings'] ) ? 'YES' : 'NO' ) . '<br>';
    if( isset( $_POST['qrcode_logo_url'] ) ) {
        echo 'Posted URL: ' . htmlspecialchars( $_POST['qrcode_logo_url'] ) . '<br>';
    }
    echo '</div>';
    ?>
    <h2>QR Code Settings</h2>
    
    <div style="max-width: 800px;">
        
        <?php if( $message ): ?>
            <div style="padding: 10px; background: #dff0d8; border: 1px solid #d6e9c6; border-radius: 4px; margin-bottom: 15px;">
                <?php echo htmlspecialchars( $message ); ?>
            </div>
        <?php endif; ?>
        
        <?php if( !empty( $logo_url ) ): ?>
            <div style="padding: 10px; background: #d9edf7; border: 1px solid #bce8f1; border-radius: 4px; margin-bottom: 15px;">
                <strong>Current Logo URL:</strong> <?php echo htmlspecialchars( $logo_url ); ?>
            </div>
        <?php endif; ?>
        
        <h3>Logo Overlay</h3>
        <p>Enter the URL of a logo image to display in the center of your QR codes. For best results, use a square image (recommended: 200x200px or larger).</p>
        
        <form method="post" action="">
            
            <p>
                <label for="qrcode_logo_url"><strong>Logo Image URL:</strong></label><br>
                <input type="text" 
                       name="qrcode_logo_url" 
                       id="qrcode_logo_url" 
                       value="<?php echo htmlspecialchars( $logo_url ); ?>" 
                       style="width: 100%; max-width: 600px; padding: 8px;"
                       placeholder="https://example.com/logo.png">
            </p>
            
            <p style="color: #666; font-size: 0.9em;">
                Examples: Direct links to images on your server, CDN, or image hosting services.<br>
                Supported formats: JPG, PNG, GIF, SVG
            </p>
            
            <?php if( $logo_url ): ?>
                <div style="margin: 20px 0; padding: 20px; background: #f5f5f5; border-radius: 8px;">
                    <h4>Current Logo Preview:</h4>
                    <img src="<?php echo htmlspecialchars( $logo_url ); ?>" 
                         style="max-width: 200px; max-height: 200px; border: 1px solid #ddd; padding: 10px; background: white;"
                         onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                    <p style="display: none; color: #d00;">Unable to load image from this URL. Please check the URL and try again.</p>
                </div>
            <?php endif; ?>
            
            <p>
                <input type="submit" name="qrcode_save_settings" value="Save Settings" class="button button-primary">
                <?php if( $logo_url ): ?>
                    <button type="button" class="button" onclick="document.getElementById('qrcode_logo_url').value=''; this.form.submit();">Clear Logo</button>
                <?php endif; ?>
            </p>
        </form>
        
        <div style="margin-top: 30px; padding: 15px; background: #e7f3ff; border-left: 4px solid #2196F3; border-radius: 4px;">
            <h4 style="margin-top: 0;">💡 Tips for Best Results:</h4>
            <ul style="margin-bottom: 0;">
                <li>Use a square image with a transparent background if possible</li>
                <li>Ensure the image URL is publicly accessible</li>
                <li>Use HTTPS URLs for better security</li>
                <li>Keep the logo simple and high contrast for better scanning</li>
                <li>Test the QR code after adding a logo to ensure it still scans properly</li>
            </ul>
        </div>
        
        <p style="margin-top: 20px;">
            <a href="<?php echo yourls_admin_url( 'index.php' ); ?>" class="button">Back to Admin</a>
        </p>
    </div>
    <?php
}

// Handle the admin page
function qrcode_do_page() {
    if( isset( $_GET['keyword'] ) ) {
        $keyword = yourls_sanitize_keyword( $_GET['keyword'] );
        
        if( yourls_keyword_is_taken( $keyword ) ) {
            $short_url = yourls_link( $keyword );
            $size = 300;
            
            qrcode_display_page( $keyword, $short_url, $size );
        } else {
            echo '<p>Error: Short URL not found.</p>';
        }
    } else {
        echo '<p>Error: No keyword specified.</p>';
    }
}

// Display QR code page
function qrcode_display_page( $keyword, $short_url, $size ) {
    $logo_url = qrcode_get_logo_url();
    ?>
    <h2>QR Code for: <?php echo htmlspecialchars( $keyword ); ?></h2>
    
    <div id="qrcode-page">
        
        <?php if( !empty( $logo_url ) ): ?>
            <div style="padding: 10px; background: #d9edf7; border: 1px solid #bce8f1; border-radius: 4px; margin-bottom: 15px;">
                <strong>Logo URL configured:</strong> <?php echo htmlspecialchars( $logo_url ); ?>
            </div>
        <?php endif; ?>
        
        <p><strong>Short URL:</strong> <a href="<?php echo htmlspecialchars( $short_url ); ?>" target="_blank"><?php echo htmlspecialchars( $short_url ); ?></a></p>
        
        <div id="qrcode-container" style="text-align: center; margin: 20px 0; padding: 20px; background: #f5f5f5; border-radius: 8px;">
            <div id="qrcode"></div>
        </div>
        
        <div style="margin: 20px 0;">
            <label for="size-slider"><strong>Size:</strong> </label>
            <input type="range" id="size-slider" min="100" max="500" value="<?php echo $size; ?>" step="10">
            <span id="size-value"><?php echo $size; ?>px</span>
        </div>
        
        <div style="margin: 20px 0;">
            <label>
                <input type="checkbox" id="logo-toggle" <?php echo $logo_url ? 'checked' : ''; ?> <?php echo $logo_url ? '' : 'disabled'; ?>>
                <strong>Show Logo Overlay</strong>
                <?php if( !$logo_url ): ?>
                    <span style="color: #999;"> (Add a logo URL in <a href="<?php echo yourls_admin_url( 'plugins.php?page=qrcode_settings' ); ?>">settings</a> first)</span>
                <?php endif; ?>
            </label>
        </div>
        
        <div style="margin: 20px 0;">
            <button id="download-btn" class="button button-primary">Download QR Code</button>
            <a href="<?php echo yourls_admin_url( 'plugins.php?page=qrcode_settings' ); ?>" class="button">Settings</a>
            <a href="<?php echo yourls_admin_url( 'index.php' ); ?>" class="button">Back to Admin</a>
        </div>
    </div>
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        let qr = null;
        let logoLoaded = false;
        const logoUrl = "<?php echo addslashes( $logo_url ); ?>";
        
        console.log('Logo URL from PHP:', logoUrl);
        console.log('Logo URL length:', logoUrl.length);
        console.log('Logo checkbox checked:', document.getElementById('logo-toggle').checked);
        
        function generateQR(size, showLogo) {
            logoLoaded = false;
            const container = document.getElementById('qrcode');
            container.innerHTML = '';
            
            qr = new QRCode(container, {
                text: "<?php echo addslashes( $short_url ); ?>",
                width: size,
                height: size,
                colorDark: "#000000",
                colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.H
            });
            
            // Hide the img element, only show canvas
            setTimeout(() => {
                const img = container.querySelector('img');
                if (img) {
                    img.style.display = 'none';
                }
            }, 50);
            
            // Add logo overlay if enabled
            if (showLogo && logoUrl && logoUrl.length > 0) {
                console.log('Attempting to add logo...');
                setTimeout(() => {
                    addLogoToQR(size);
                }, 500);
            } else {
                console.log('Logo not added. showLogo:', showLogo, 'logoUrl:', logoUrl);
                logoLoaded = true; // Mark as complete even without logo
            }
        }
        
        function addLogoToQR(qrSize) {
            const canvas = document.querySelector('#qrcode canvas');
            if (!canvas) {
                console.error('Canvas not found');
                logoLoaded = true;
                return;
            }
            
            console.log('Canvas found, loading logo...');
            const ctx = canvas.getContext('2d');
            
            // Create a temporary canvas to convert the image
            const tempCanvas = document.createElement('canvas');
            const tempCtx = tempCanvas.getContext('2d');
            const logo = new Image();
            
            logo.crossOrigin = "anonymous";
            
            logo.onload = function() {
                console.log('Logo loaded successfully, converting to data URL...');
                try {
                    // Set temp canvas size to logo size
                    tempCanvas.width = logo.width;
                    tempCanvas.height = logo.height;
                    
                    console.log('Drawing to temp canvas...');
                    // Draw logo to temp canvas
                    tempCtx.drawImage(logo, 0, 0);
                    
                    console.log('Converting temp canvas to data URL...');
                    // Convert to data URL (this will work if CORS is enabled)
                    const dataURL = tempCanvas.toDataURL('image/png');
                    console.log('Data URL created successfully, length:', dataURL.length);
                    
                    // Draw directly to main canvas from data URL
                    const finalLogo = new Image();
                    finalLogo.onload = function() {
                        console.log('Final logo loaded from data URL');
                        const logoSize = qrSize * 0.3;
                        const x = (qrSize - logoSize) / 2;
                        const y = (qrSize - logoSize) / 2;
                        
                        // Get the actual canvas again to make sure we have it
                        const mainCanvas = document.querySelector('#qrcode canvas');
                        if (!mainCanvas) {
                            console.error('Main canvas not found!');
                            logoLoaded = true;
                            return;
                        }
                        console.log('Main canvas dimensions:', mainCanvas.width, 'x', mainCanvas.height);
                        console.log('Drawing logo at position:', x, y, 'with size:', logoSize);
                        
                        const mainCtx = mainCanvas.getContext('2d');
                        
                        // Draw white background for logo
                        mainCtx.fillStyle = '#ffffff';
                        mainCtx.fillRect(x - 5, y - 5, logoSize + 10, logoSize + 10);
                        console.log('White background drawn');
                        
                        // Draw logo
                        mainCtx.drawImage(finalLogo, x, y, logoSize, logoSize);
                        console.log('Logo drawn successfully on main canvas!');
                        
                        // Force a visual refresh
                        mainCanvas.style.display = 'none';
                        mainCanvas.offsetHeight; // Force reflow
                        mainCanvas.style.display = 'block';
                        
                        logoLoaded = true;
                    };
                    finalLogo.onerror = function() {
                        console.error('Failed to load final logo from data URL');
                        logoLoaded = true;
                    };
                    finalLogo.src = dataURL;
                    
                } catch(e) {
                    console.error('Error converting logo (CORS issue):', e);
                    console.log('Drawing logo directly (download may not work)...');
                    
                    // Fallback: draw directly
                    const logoSize = qrSize * 0.3;
                    const x = (qrSize - logoSize) / 2;
                    const y = (qrSize - logoSize) / 2;
                    
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(x - 5, y - 5, logoSize + 10, logoSize + 10);
                    ctx.drawImage(logo, x, y, logoSize, logoSize);
                    console.warn('Logo drawn but canvas is tainted - download will fail');
                    logoLoaded = true;
                }
            };
            
            logo.onerror = function() {
                console.error('Failed to load logo with CORS');
                logoLoaded = true;
                alert('Unable to load logo. Make sure the image URL is correct and the server allows CORS.\n\nTo fix this:\n1. Host the logo on the same domain as YOURLS, or\n2. Enable CORS on your image server');
            };
            
            console.log('Setting logo src to:', logoUrl);
            logo.src = logoUrl;
        }
        
        // Initial generation
        const initialShowLogo = document.getElementById('logo-toggle').checked;
        console.log('Initial logo toggle:', initialShowLogo);
        generateQR(<?php echo $size; ?>, initialShowLogo);
        
        // Size slider
        document.getElementById('size-slider').addEventListener('input', function(e) {
            const size = parseInt(e.target.value);
            document.getElementById('size-value').textContent = size + 'px';
            const showLogo = document.getElementById('logo-toggle').checked;
            generateQR(size, showLogo);
        });
        
        // Logo toggle
        document.getElementById('logo-toggle').addEventListener('change', function(e) {
            const size = parseInt(document.getElementById('size-slider').value);
            generateQR(size, e.target.checked);
        });
        
        // Download button - wait for logo to load
        document.getElementById('download-btn').addEventListener('click', function() {
            console.log('Download button clicked');
            
            const canvas = document.querySelector('#qrcode canvas');
            console.log('Canvas found for download:', canvas !== null);
            
            if (canvas) {
                try {
                    const url = canvas.toDataURL('image/png');
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = 'qrcode-<?php echo htmlspecialchars( $keyword ); ?>.png';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    console.log('Download initiated');
                } catch(e) {
                    console.error('Download error:', e);
                    alert('Error downloading QR code: ' + e.message);
                }
            } else {
                console.error('Canvas not found');
                alert('QR code not ready. Please wait a moment and try again.');
            }
        });
    </script>
    <?php
}

// Add API endpoint for QR code generation
yourls_add_filter( 'api_action_qrcode', 'qrcode_api_handler' );
function qrcode_api_handler() {
    if( !isset( $_REQUEST['shorturl'] ) ) {
        return array(
            'statusCode' => 400,
            'simple' => 'Error: shorturl parameter required',
            'message' => 'Please provide a shorturl parameter'
        );
    }
    
    $keyword = yourls_sanitize_keyword( $_REQUEST['shorturl'] );
    
    if( !yourls_keyword_is_taken( $keyword ) ) {
        return array(
            'statusCode' => 404,
            'simple' => 'Error: URL not found',
            'message' => 'The short URL does not exist'
        );
    }
    
    $short_url = yourls_link( $keyword );
    $qr_url = yourls_admin_url( 'plugins.php?page=qrcode&keyword=' . $keyword );
    
    return array(
        'statusCode' => 200,
        'simple' => 'Success',
        'message' => 'QR code available',
        'qrcode_url' => $qr_url,
        'shorturl' => $short_url
    );
}