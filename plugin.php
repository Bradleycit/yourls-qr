<?php
/*
 * Plugin Name: QR Code Generator
 * Plugin URI: https://github.com/bradleycit
 * Description: Generates QR codes for short links with logo overlay, inline admin previews, and optional Discord notifications on link creation.
 * Version: 2.0.0
 * Author: Bradley
 * Author URI: https://bradleycit.com
 */

if ( !defined( 'YOURLS_ABSPATH' ) ) die();

define( 'QRCODE_UPLOAD_DIR', YOURLS_ABSPATH . '/user/yourls-qr-logo' );
define( 'QRCODE_UPLOAD_URL', YOURLS_SITE . '/user/yourls-qr-logo' );

if ( !is_dir( QRCODE_UPLOAD_DIR ) ) @mkdir( QRCODE_UPLOAD_DIR, 0755, true );

// -------------------------------------------------------
// Register admin pages
// -------------------------------------------------------

yourls_add_action( 'plugins_loaded', 'qrcode_init' );

function qrcode_init() {
    yourls_register_plugin_page( 'qrcode',          'QR Codes',          'qrcode_do_page' );
    yourls_register_plugin_page( 'qrcode_settings', 'QR Code Settings',  'qrcode_settings_page' );
}

// -------------------------------------------------------
// Hook: send Discord notification on new link creation
// -------------------------------------------------------

yourls_add_action( 'add_new_link', 'qrcode_on_new_link' );

function qrcode_on_new_link( $args ) {
    // args: [0]=url, [1]=keyword, [2]=title
    $keyword = isset( $args[1] ) ? $args[1] : '';
    if ( empty( $keyword ) ) return;

    $webhook = yourls_get_option( 'qrcode_discord_webhook', '' );
    if ( empty( $webhook ) ) return;

    $short_url = yourls_link( $keyword );
    qrcode_send_discord_notification( $keyword, $short_url, $webhook );
}

// -------------------------------------------------------
// QR code generation via qrserver.com API
// -------------------------------------------------------

function qrcode_generate_png( $url, $size = 400 ) {
    $api_url = 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . urlencode( $url );

    if ( function_exists( 'curl_init' ) ) {
        $ch = curl_init( $api_url );
        curl_setopt_array( $ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT        => 10,
        ) );
        $data      = curl_exec( $ch );
        $http_code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        curl_close( $ch );
        if ( $http_code !== 200 || !$data ) return false;
    } else {
        $data = @file_get_contents( $api_url );
        if ( !$data ) return false;
    }

    if ( !function_exists( 'imagecreatefromstring' ) ) return false;

    $qr = @imagecreatefromstring( $data );
    if ( !$qr ) return false;

    // Overlay logo if set
    $logo_file = yourls_get_option( 'qrcode_logo_file', '' );
    if ( $logo_file ) {
        $logo_path = QRCODE_UPLOAD_DIR . '/' . $logo_file;
        if ( file_exists( $logo_path ) ) {
            $logo = qrcode_load_image( $logo_path );
            if ( $logo ) {
                $logo_size = (int) floor( $size * 0.25 );
                $pad       = 6;
                $x         = (int) ( ( $size - $logo_size ) / 2 );
                $y         = (int) ( ( $size - $logo_size ) / 2 );
                $white     = imagecolorallocate( $qr, 255, 255, 255 );
                $black     = imagecolorallocate( $qr, 0, 0, 0 );
                imagefilledrectangle( $qr, $x - $pad, $y - $pad, $x + $logo_size + $pad, $y + $logo_size + $pad, $white );
                imagerectangle( $qr, $x - $pad, $y - $pad, $x + $logo_size + $pad, $y + $logo_size + $pad, $black );
                imagecopyresampled( $qr, $logo, $x, $y, 0, 0, $logo_size, $logo_size, imagesx( $logo ), imagesy( $logo ) );
                imagedestroy( $logo );
            }
        }
    }

    ob_start();
    imagepng( $qr, null, 9 );
    $png = ob_get_clean();
    imagedestroy( $qr );
    return $png;
}

function qrcode_load_image( $path ) {
    $ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
    switch ( $ext ) {
        case 'png':  return imagecreatefrompng( $path );
        case 'jpg':
        case 'jpeg': return imagecreatefromjpeg( $path );
        case 'gif':  return imagecreatefromgif( $path );
    }
    return false;
}

// -------------------------------------------------------
// Discord notification
// -------------------------------------------------------

function qrcode_send_discord_notification( $keyword, $short_url, $webhook = '' ) {
    if ( empty( $webhook ) ) {
        $webhook = yourls_get_option( 'qrcode_discord_webhook', '' );
    }
    if ( empty( $webhook ) ) return array( false, 'No webhook configured' );

    $png = qrcode_generate_png( $short_url, 400 );
    if ( !$png ) return array( false, 'Failed to generate QR code image' );

    $boundary = '----QRBoundary' . uniqid();
    $hostname = parse_url( $short_url, PHP_URL_HOST );

    $json = json_encode( array(
        'content' => '',
        'embeds'  => array( array(
            'title'       => 'New short link: ' . $keyword,
            'description' => $short_url,
            'color'       => 5814783,
            'image'       => array( 'url' => 'attachment://qrcode.png' ),
            'footer'      => array( 'text' => $hostname ),
            'timestamp'   => date( 'c' ),
        ) ),
    ) );

    $body  = "--$boundary\r\n";
    $body .= "Content-Disposition: form-data; name=\"payload_json\"\r\n";
    $body .= "Content-Type: application/json\r\n\r\n";
    $body .= $json . "\r\n";
    $body .= "--$boundary\r\n";
    $body .= "Content-Disposition: form-data; name=\"file\"; filename=\"qrcode.png\"\r\n";
    $body .= "Content-Type: image/png\r\n\r\n";
    $body .= $png . "\r\n";
    $body .= "--$boundary--\r\n";

    $ch = curl_init( $webhook );
    curl_setopt_array( $ch, array(
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => array(
            "Content-Type: multipart/form-data; boundary=$boundary",
            "Content-Length: " . strlen( $body ),
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_TIMEOUT        => 15,
    ) );
    $response  = curl_exec( $ch );
    $http_code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
    $curl_err  = curl_error( $ch );
    curl_close( $ch );

    if ( $curl_err ) return array( false, 'cURL error: ' . $curl_err );
    if ( $http_code >= 200 && $http_code < 300 ) return array( true, null );

    $msg = 'HTTP ' . $http_code;
    if ( $response ) {
        $decoded = json_decode( $response, true );
        if ( isset( $decoded['message'] ) ) $msg .= ': ' . $decoded['message'];
    }
    return array( false, $msg );
}

// -------------------------------------------------------
// Inline QR preview in admin link table
// -------------------------------------------------------

yourls_add_action( 'html_head', 'qrcode_admin_scripts' );

function qrcode_admin_scripts() {
    if ( !yourls_is_admin() || basename( $_SERVER['SCRIPT_NAME'] ) !== 'index.php' ) return;
    $logo_url = qrcode_get_logo_url();
    ?>
    <style>
        .qr-thumb { display:inline-block; margin-left:8px; vertical-align:middle; cursor:pointer; }
        .qr-thumb canvas { border:1px solid #ddd; border-radius:3px; }
        .qr-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:9998; }
        .qr-overlay.on { display:block; }
        .qr-modal { display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%);
                    background:#fff; padding:24px; border-radius:8px; box-shadow:0 6px 24px rgba(0,0,0,.3);
                    z-index:9999; text-align:center; min-width:240px; }
        .qr-modal.on { display:block; }
        .qr-modal h3 { margin:0 0 12px; font-size:1em; }
        .qr-modal-close { position:absolute; top:8px; right:10px; background:#e53935; color:#fff;
                          border:none; border-radius:50%; width:26px; height:26px; cursor:pointer;
                          font-size:15px; line-height:26px; padding:0; }
        .qr-dl-btn { margin-top:14px; padding:8px 18px; background:#388e3c; color:#fff;
                     border:none; border-radius:4px; cursor:pointer; font-size:.9em; }
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
    (function(){
        const LOGO = <?php echo json_encode( $logo_url ); ?>;

        function waitCanvas(el, cb) {
            (function check(){ const c = el.querySelector('canvas'); c ? cb(c) : requestAnimationFrame(check); })();
        }
        function overlayLogo(canvas, size) {
            if (!LOGO) return;
            const ctx = canvas.getContext('2d'), img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = function(){
                const ls = Math.floor(size*.25), pad = 6, x = (size-ls)/2, y = (size-ls)/2;
                ctx.fillStyle = '#fff'; ctx.fillRect(x-pad, y-pad, ls+pad*2, ls+pad*2);
                ctx.strokeStyle = '#000'; ctx.lineWidth = 2; ctx.strokeRect(x-pad, y-pad, ls+pad*2, ls+pad*2);
                ctx.drawImage(img, x, y, ls, ls);
            };
            img.src = LOGO + '?t=' + Date.now();
        }
        function makeQR(container, url, size) {
            container.innerHTML = '';
            new QRCode(container, {text:url, width:size, height:size, colorDark:'#000', colorLight:'#fff', correctLevel:QRCode.CorrectLevel.H});
            waitCanvas(container, function(c){
                const i = container.querySelector('img'); if (i) i.style.display='none';
                overlayLogo(c, size);
            });
        }

        // Modal
        const overlay = document.createElement('div'); overlay.className = 'qr-overlay';
        const modal   = document.createElement('div'); modal.className   = 'qr-modal';
        modal.innerHTML = '<button class="qr-modal-close" id="qr-close">✕</button><h3 id="qr-modal-title"></h3><div id="qr-modal-canvas"></div><button class="qr-dl-btn" id="qr-dl">Download</button>';
        document.addEventListener('DOMContentLoaded', function(){
            document.body.appendChild(overlay);
            document.body.appendChild(modal);
            document.getElementById('qr-close').addEventListener('click', closeModal);
            overlay.addEventListener('click', closeModal);
        });
        function closeModal(){ overlay.classList.remove('on'); modal.classList.remove('on'); }
        function openModal(keyword, url){
            document.getElementById('qr-modal-title').textContent = 'QR: ' + keyword;
            const mc = document.getElementById('qr-modal-canvas');
            makeQR(mc, url, 360);
            document.getElementById('qr-dl').onclick = function(){
                setTimeout(function(){
                    const c = mc.querySelector('canvas');
                    if (!c) return;
                    const a = document.createElement('a');
                    a.href = c.toDataURL('image/png');
                    a.download = 'qrcode-' + keyword + '.png';
                    a.click();
                }, 300);
            };
            overlay.classList.add('on');
            modal.classList.add('on');
        }

        document.addEventListener('DOMContentLoaded', function(){
            document.querySelectorAll('tr[id^="id-"]').forEach(function(row){
                const keyword = row.id.replace('id-', '');
                const a = row.querySelector('td.url small a');
                if (!a) return;
                const url = a.href;
                const wrap = document.createElement('span');
                wrap.className = 'qr-thumb';
                wrap.title = 'Click to enlarge / download';
                wrap.addEventListener('click', function(){ openModal(keyword, url); });
                a.parentNode.appendChild(wrap);
                makeQR(wrap, url, 56);
            });
        });
    })();
    </script>
    <?php
}

// -------------------------------------------------------
// Action link on each row
// -------------------------------------------------------

yourls_add_filter( 'action_links', 'qrcode_action_link' );

function qrcode_action_link( $actions, $keyword ) {
    $url = yourls_admin_url( 'plugins.php?page=qrcode&keyword=' . urlencode( $keyword ) );
    $actions .= ' | <a href="' . $url . '" title="QR Code">QR</a>';
    return $actions;
}

// -------------------------------------------------------
// QR code page (view + download)
// -------------------------------------------------------

function qrcode_do_page() {
    if ( !isset( $_GET['keyword'] ) ) {
        echo '<p>No keyword specified. <a href="' . yourls_admin_url( 'index.php' ) . '">Back to admin</a></p>';
        return;
    }

    $keyword = yourls_sanitize_keyword( $_GET['keyword'] );
    if ( !yourls_keyword_is_taken( $keyword ) ) {
        echo '<p>Short URL not found.</p>';
        return;
    }

    $short_url = yourls_link( $keyword );
    $logo_url  = qrcode_get_logo_url();

    // Handle manual Discord send
    $discord_msg = '';
    if ( isset( $_POST['qr_send_discord'] ) && yourls_verify_nonce( 'qr-discord-' . $keyword ) ) {
        list( $ok, $err ) = qrcode_send_discord_notification( $keyword, $short_url );
        $discord_msg = $ok
            ? '<p style="color:green;font-weight:bold;">✅ Sent to Discord!</p>'
            : '<p style="color:red;font-weight:bold;">❌ Discord failed: ' . htmlspecialchars( $err ) . '</p>';
    }
    ?>
    <h2>QR Code: <?php echo htmlspecialchars( $keyword ); ?></h2>
    <p><strong>Short URL:</strong> <a href="<?php echo htmlspecialchars( $short_url ); ?>" target="_blank"><?php echo htmlspecialchars( $short_url ); ?></a></p>

    <?php echo $discord_msg; ?>

    <div id="qrcode-wrap" style="margin:20px 0;text-align:center;padding:20px;background:#f9f9f9;border:1px solid #ddd;border-radius:6px;display:inline-block;min-width:300px;">
        <div id="qrcode-large"></div>
        <?php if ( $logo_url ) : ?>
            <p style="font-size:.8em;color:#888;margin:8px 0 0;">Logo overlay appears in downloaded file.</p>
        <?php endif; ?>
    </div>

    <div style="margin:16px 0;">
        <label><strong>Size:</strong>
            <input type="range" id="qr-size" min="100" max="600" value="300" step="10" style="vertical-align:middle;">
            <span id="qr-size-val">300px</span>
        </label>
    </div>

    <div style="margin:16px 0;display:flex;gap:10px;flex-wrap:wrap;">
        <button id="qr-download" class="button button-primary">⬇ Download PNG</button>
        <?php if ( yourls_get_option( 'qrcode_discord_webhook', '' ) ) : ?>
            <form method="post" style="margin:0;">
                <input type="hidden" name="nonce" value="<?php echo yourls_create_nonce( 'qr-discord-' . $keyword ); ?>">
                <input type="hidden" name="keyword" value="<?php echo htmlspecialchars( $keyword ); ?>">
                <button type="submit" name="qr_send_discord" class="button">📨 Send to Discord</button>
            </form>
        <?php endif; ?>
        <a href="<?php echo yourls_admin_url( 'plugins.php?page=qrcode_settings' ); ?>" class="button">⚙ Settings</a>
        <a href="<?php echo yourls_admin_url( 'index.php' ); ?>" class="button">← Back</a>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
    (function(){
        const LOGO      = <?php echo json_encode( $logo_url ); ?>;
        const SHORT_URL = <?php echo json_encode( $short_url ); ?>;
        const KEYWORD   = <?php echo json_encode( $keyword ); ?>;

        function waitCanvas(el, cb) {
            (function check(){ const c = el.querySelector('canvas'); c ? cb(c) : requestAnimationFrame(check); })();
        }
        function overlayLogo(canvas, size) {
            if (!LOGO) return;
            const ctx = canvas.getContext('2d'), img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = function(){
                const ls = Math.floor(size*.25), pad=6, x=(size-ls)/2, y=(size-ls)/2;
                ctx.fillStyle='#fff'; ctx.fillRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.strokeStyle='#000'; ctx.lineWidth=2; ctx.strokeRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.drawImage(img,x,y,ls,ls);
            };
            img.src = LOGO + '?t=' + Date.now();
        }
        function render(size) {
            const el = document.getElementById('qrcode-large');
            el.innerHTML = '';
            new QRCode(el, {text:SHORT_URL, width:size, height:size, colorDark:'#000', colorLight:'#fff', correctLevel:QRCode.CorrectLevel.H});
            waitCanvas(el, function(c){
                const i = el.querySelector('img'); if (i) i.style.display='none';
                overlayLogo(c, size);
            });
        }
        render(300);
        document.getElementById('qr-size').addEventListener('input', function(){
            const s = +this.value;
            document.getElementById('qr-size-val').textContent = s + 'px';
            render(s);
        });
        document.getElementById('qr-download').addEventListener('click', function(){
            setTimeout(function(){
                const c = document.querySelector('#qrcode-large canvas');
                if (!c) return;
                const a = document.createElement('a');
                a.href = c.toDataURL('image/png');
                a.download = 'qrcode-' + KEYWORD + '.png';
                a.click();
            }, 400);
        });
    })();
    </script>
    <?php
}

// -------------------------------------------------------
// Settings page
// -------------------------------------------------------

yourls_add_action( 'admin_init', 'qrcode_handle_settings_post' );

function qrcode_handle_settings_post() {
    if ( isset( $_POST['qrcode_save'] ) && yourls_verify_nonce( 'qrcode-settings' ) ) {
        // Webhook
        yourls_update_option( 'qrcode_discord_webhook', trim( $_POST['qrcode_discord_webhook'] ) );
        // Auto-notify toggle
        yourls_update_option( 'qrcode_discord_auto', isset( $_POST['qrcode_discord_auto'] ) ? '1' : '0' );

        // Logo upload
        if ( !empty( $_FILES['qrcode_logo']['name'] ) ) {
            $f   = $_FILES['qrcode_logo'];
            $ext = strtolower( pathinfo( $f['name'], PATHINFO_EXTENSION ) );
            if ( in_array( $ext, array( 'png', 'jpg', 'jpeg', 'gif' ) ) && $f['error'] === UPLOAD_ERR_OK ) {
                $dest = QRCODE_UPLOAD_DIR . '/logo.' . $ext;
                if ( move_uploaded_file( $f['tmp_name'], $dest ) ) {
                    yourls_update_option( 'qrcode_logo_file', 'logo.' . $ext );
                }
            }
        }

        // Remove logo
        if ( isset( $_POST['qrcode_remove_logo'] ) ) {
            $file = yourls_get_option( 'qrcode_logo_file', '' );
            if ( $file && file_exists( QRCODE_UPLOAD_DIR . '/' . $file ) ) {
                @unlink( QRCODE_UPLOAD_DIR . '/' . $file );
            }
            yourls_delete_option( 'qrcode_logo_file' );
        }

        yourls_redirect( yourls_admin_url( 'plugins.php?page=qrcode_settings&saved=1' ) );
        exit;
    }
}

function qrcode_settings_page() {
    $webhook  = yourls_get_option( 'qrcode_discord_webhook', '' );
    $auto     = yourls_get_option( 'qrcode_discord_auto',    '1' );
    $logo     = yourls_get_option( 'qrcode_logo_file',       '' );
    $logo_url = qrcode_get_logo_url();
    $nonce    = yourls_create_nonce( 'qrcode-settings' );
    ?>
    <h2>QR Code Settings</h2>

    <?php if ( isset( $_GET['saved'] ) ) : ?>
        <p style="color:green;font-weight:bold;">✅ Settings saved.</p>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" style="max-width:560px;">
        <input type="hidden" name="nonce" value="<?php echo $nonce; ?>">

        <h3>Logo</h3>
        <?php if ( $logo_url ) : ?>
            <p><img src="<?php echo htmlspecialchars( $logo_url ); ?>" style="max-height:80px;border:1px solid #ddd;padding:4px;border-radius:4px;"> &nbsp;
            <input type="submit" name="qrcode_remove_logo" value="Remove Logo" onclick="return confirm('Remove logo?');" class="button"></p>
        <?php endif; ?>
        <p>
            <label><strong>Upload Logo</strong> (PNG/JPG/GIF)<br>
            <input type="file" name="qrcode_logo" accept="image/png,image/jpeg,image/gif"></label>
            <small style="display:block;color:#666;margin-top:4px;">Overlaid in the center of every QR code. Recommended: square PNG with transparent background.</small>
        </p>

        <h3 style="margin-top:28px;">Discord Notifications</h3>
        <p>
            <label><strong>Webhook URL</strong><br>
            <input type="text" name="qrcode_discord_webhook" value="<?php echo htmlspecialchars( $webhook ); ?>" style="width:100%" placeholder="https://discord.com/api/webhooks/..."></label>
        </p>
        <p>
            <label>
                <input type="checkbox" name="qrcode_discord_auto" value="1" <?php echo ( $auto === '1' ) ? 'checked' : ''; ?>>
                <strong>Auto-notify Discord when a new short link is created</strong>
            </label>
            <small style="display:block;color:#666;margin-top:4px;">Sends the QR code image to Discord automatically on every new link. You can also send manually from any link's QR page.</small>
        </p>

        <p style="margin-top:20px;"><input type="submit" name="qrcode_save" value="Save Settings" class="button button-primary"></p>
    </form>

    <div style="margin-top:30px;padding:14px;background:#e8f4fd;border-left:4px solid #2196F3;border-radius:4px;max-width:560px;">
        <strong>System check:</strong><br>
        GD Library: <?php echo function_exists( 'imagecreatefromstring' ) ? '<span style="color:green">✓ Available</span>' : '<span style="color:red">✗ Not available</span>'; ?><br>
        cURL: <?php echo function_exists( 'curl_init' ) ? '<span style="color:green">✓ Available</span>' : '<span style="color:red">✗ Not available</span>'; ?><br>
        Logo: <?php echo $logo ? '<span style="color:green">✓ ' . htmlspecialchars( $logo ) . '</span>' : '<span style="color:#888">None set</span>'; ?><br>
        Discord webhook: <?php echo $webhook ? '<span style="color:green">✓ Configured</span>' : '<span style="color:#888">Not set</span>'; ?>
    </div>
    <?php
}

// -------------------------------------------------------
// API handler
// -------------------------------------------------------

yourls_add_filter( 'api_action_qrcode', 'qrcode_api_handler' );

function qrcode_api_handler() {
    if ( !isset( $_REQUEST['shorturl'] ) ) return array( 'statusCode' => 400, 'simple' => 'shorturl required' );
    $kw = yourls_sanitize_keyword( $_REQUEST['shorturl'] );
    if ( !yourls_keyword_is_taken( $kw ) ) return array( 'statusCode' => 404, 'simple' => 'Not found' );
    $short = yourls_link( $kw );
    return array(
        'statusCode' => 200,
        'simple'     => 'Success',
        'qrcode_url' => yourls_admin_url( 'plugins.php?page=qrcode&keyword=' . $kw ),
        'shorturl'   => $short,
    );
}

// -------------------------------------------------------
// Helper
// -------------------------------------------------------

function qrcode_get_logo_url() {
    $file = yourls_get_option( 'qrcode_logo_file', '' );
    return $file ? QRCODE_UPLOAD_URL . '/' . $file : '';
}
