<?php
/*
Plugin Name: QR Code Generator
Plugin URI: https://github.com/yourname/yourls-qr-code
Description: Generates QR codes for shortened URLs
Version: 1.2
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
    ?>
    <h2>QR Code for: <?php echo htmlspecialchars( $keyword ); ?></h2>
    
    <div id="qrcode-page">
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
            <button id="download-btn" class="button button-primary">Download QR Code</button>
            <a href="<?php echo yourls_admin_url( 'index.php' ); ?>" class="button">Back to Admin</a>
        </div>
    </div>
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        let qr = null;
        
        function generateQR(size) {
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
        }
        
        // Initial generation
        generateQR(<?php echo $size; ?>);
        
        // Size slider
        document.getElementById('size-slider').addEventListener('input', function(e) {
            const size = parseInt(e.target.value);
            document.getElementById('size-value').textContent = size + 'px';
            generateQR(size);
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