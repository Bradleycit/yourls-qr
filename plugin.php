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
    $actions .= ' | <a href="' . $qr_link . '" title="Generate QR Code" target="_blank">QR</a>';
    return $actions;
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
        const logoUrl = "<?php echo addslashes( $logo_url ); ?>";
        
        console.log('Logo URL from PHP:', logoUrl);
        
        function generateQR(size, showLogo) {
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
            
            // Add logo overlay if enabled
            if (showLogo && logoUrl) {
                console.log('Adding logo to QR code...');
                setTimeout(() => {
                    addLogoToQR(size);
                }, 200);
            }
        }
        
        function addLogoToQR(qrSize) {
            const canvas = document.querySelector('#qrcode canvas');
            if (!canvas) {
                console.error('Canvas not found');
                return;
            }
            
            const ctx = canvas.getContext('2d');
            const logo = new Image();
            logo.crossOrigin = "anonymous";
            
            logo.onload = function() {
                console.log('Logo loaded successfully');
                // Logo size is 30% of QR code size
                const logoSize = qrSize * 0.3;
                const x = (qrSize - logoSize) / 2;
                const y = (qrSize - logoSize) / 2;
                
                // Draw white background for logo
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(x - 5, y - 5, logoSize + 10, logoSize + 10);
                
                // Draw logo
                ctx.drawImage(logo, x, y, logoSize, logoSize);
            };
            
            logo.onerror = function() {
                console.error('Failed to load logo from URL:', logoUrl);
                alert('Unable to load logo. Please check the logo URL in settings.\n\nURL: ' + logoUrl);
            };
            
            console.log('Loading logo from:', logoUrl);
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
        
        // Download button
        document.getElementById('download-btn').addEventListener('click', function() {
            const canvas = document.querySelector('#qrcode canvas');
            if (canvas) {
                const url = canvas.toDataURL('image/png');
                const a = document.createElement('a');
                a.href = url;
                a.download = 'qrcode-<?php echo htmlspecialchars( $keyword ); ?>.png';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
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