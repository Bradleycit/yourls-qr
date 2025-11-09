<?php
/*
Plugin Name: QR Code Generator (with Discord - API Version)
Description: Generates QR codes using QR Server API with Discord notifications
Version: 1.7.2-api
Author: Bradley
*/

// This version uses qr-server.com API instead of phpqrcode library
// No additional files needed!

define('QRCODE_UPLOAD_DIR', YOURLS_ABSPATH . '/user/yourls-qr-logo');
define('QRCODE_UPLOAD_URL', YOURLS_SITE . '/user/yourls-qr-logo');
define('QRCODE_OPTION_NAME', 'qrcode_logo_file');
define('QRCODE_DISCORD_WEBHOOK', 'qrcode_discord_webhook');

if (!is_dir(QRCODE_UPLOAD_DIR)) @mkdir(QRCODE_UPLOAD_DIR, 0755, true);

// ---------------------------------------------------------------------
//  GENERATE QR CODE USING API
// ---------------------------------------------------------------------
function qrcode_generate_png_api($url, $size = 400) {
    try {
        // Use QR Server API to generate QR code
        $api_url = 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . urlencode($url);
        
        // Check if we can make external requests
        if (!ini_get('allow_url_fopen') && !function_exists('curl_init')) {
            error_log('QR Gen: No method available for external requests (allow_url_fopen disabled, curl not available)');
            return false;
        }
        
        // Try curl first
        if (function_exists('curl_init')) {
            $ch = curl_init($api_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $qr_image = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_error = curl_error($ch);
            curl_close($ch);
            
            if ($curl_error) {
                error_log('QR Gen: cURL error - ' . $curl_error);
                return false;
            }
            
            if ($http_code !== 200) {
                error_log('QR Gen: API returned HTTP ' . $http_code);
                return false;
            }
        } else {
            // Fallback to file_get_contents
            $qr_image = @file_get_contents($api_url);
        }
        
        if (!$qr_image) {
            error_log('QR Gen: Failed to fetch from API');
            return false;
        }
        
        // Verify it's actually an image
        if (!function_exists('imagecreatefromstring')) {
            error_log('QR Gen: GD library not available');
            return false;
        }
        
        $qr = @imagecreatefromstring($qr_image);
        if (!$qr) {
            error_log('QR Gen: Failed to create image from API response');
            return false;
        }
        
        // Add logo if available
        $logo_file = yourls_get_option(QRCODE_OPTION_NAME);
        if ($logo_file) {
            $logo_path = QRCODE_UPLOAD_DIR . '/' . $logo_file;
            if (file_exists($logo_path)) {
                $logo = qrcode_load_image($logo_path);
                if ($logo) {
                    $logo_size = floor($size * 0.25);
                    $logo_x = ($size - $logo_size) / 2;
                    $logo_y = ($size - $logo_size) / 2;
                    $padding = 6;
                    
                    // White background
                    $white = imagecolorallocate($qr, 255, 255, 255);
                    imagefilledrectangle($qr, $logo_x - $padding, $logo_y - $padding, 
                                        $logo_x + $logo_size + $padding, $logo_y + $logo_size + $padding, $white);
                    
                    // Black border
                    $black = imagecolorallocate($qr, 0, 0, 0);
                    imagerectangle($qr, $logo_x - $padding, $logo_y - $padding,
                                  $logo_x + $logo_size + $padding, $logo_y + $logo_size + $padding, $black);
                    
                    // Resize and place logo
                    imagecopyresampled($qr, $logo, $logo_x, $logo_y, 0, 0, 
                                     $logo_size, $logo_size, imagesx($logo), imagesy($logo));
                    imagedestroy($logo);
                    error_log('QR Gen: Logo overlay added');
                }
            }
        }
        
        // Convert to PNG string
        ob_start();
        imagepng($qr, null, 9);
        $png_data = ob_get_clean();
        imagedestroy($qr);
        
        error_log('QR Gen: Success - generated ' . strlen($png_data) . ' bytes');
        return $png_data;
    } catch (Exception $e) {
        error_log('QR Gen: Exception - ' . $e->getMessage());
        return false;
    }
}

function qrcode_load_image($path) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    switch ($ext) {
        case 'png': return imagecreatefrompng($path);
        case 'jpg':
        case 'jpeg': return imagecreatefromjpeg($path);
        case 'gif': return imagecreatefromgif($path);
        default: return false;
    }
}

// ---------------------------------------------------------------------
//  DISCORD NOTIFICATION
// ---------------------------------------------------------------------
function qrcode_send_discord_notification($keyword, $short_url) {
    $webhook = yourls_get_option(QRCODE_DISCORD_WEBHOOK);
    if (empty($webhook)) {
        error_log('QR Discord: No webhook configured');
        return [false, 'No webhook configured'];
    }

    try {
        $qr_image = qrcode_generate_png_api($short_url, 400);
        if (!$qr_image) {
            error_log('QR Discord: Failed to generate PNG');
            return [false, 'Failed to generate QR code image'];
        }

        // Extract domain from short URL
        $parsed = parse_url($short_url);
        $domain = $parsed['host'] ?? 'Unknown';

        $boundary = '----WebKitFormBoundary' . uniqid();
        $payload = '';

        $json_data = json_encode([
            'content' => 'QR Code Generated',
            'embeds' => [[
                'title' => 'QR Code: ' . $keyword . ' (' . $domain . ')',
                'description' => $short_url,
                'color' => 5814783,
                'image' => ['url' => 'attachment://qrcode.png'],
                'timestamp' => date('c')
            ]]
        ]);

        $payload .= "--$boundary\r\n";
        $payload .= "Content-Disposition: form-data; name=\"payload_json\"\r\n";
        $payload .= "Content-Type: application/json\r\n\r\n";
        $payload .= $json_data . "\r\n";

        $payload .= "--$boundary\r\n";
        $payload .= "Content-Disposition: form-data; name=\"file\"; filename=\"qrcode.png\"\r\n";
        $payload .= "Content-Type: image/png\r\n\r\n";
        $payload .= $qr_image . "\r\n";  // Send image data directly, no temp file needed!
        $payload .= "--$boundary--\r\n";

        $ch = curl_init($webhook);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: multipart/form-data; boundary=$boundary",
            "Content-Length: " . strlen($payload)
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        if ($curl_error) {
            error_log('QR Discord: cURL error - ' . $curl_error);
            return [false, 'cURL error: ' . $curl_error];
        }
        
        if ($http_code >= 200 && $http_code < 300) {
            error_log('QR Discord: Notification sent successfully');
            return [true, null];
        } else {
            error_log('QR Discord: HTTP ' . $http_code . ' - ' . $response);
            $error_detail = 'HTTP ' . $http_code;
            if ($response) {
                $json_response = json_decode($response, true);
                if (isset($json_response['message'])) {
                    $error_detail .= ': ' . $json_response['message'];
                } else {
                    $error_detail .= ': ' . substr($response, 0, 100);
                }
            }
            return [false, $error_detail];
        }
    } catch (Exception $e) {
        error_log('QR Discord notification failed: ' . $e->getMessage());
        return [false, 'Exception: ' . $e->getMessage()];
    }
}

// All the rest of your plugin code stays the same...
// (I'll include the full plugin below)

yourls_add_filter('action_links', 'qrcode_action_link');
function qrcode_action_link($actions, $keyword) {
    $qr_link = yourls_admin_url('plugins.php?page=qrcode&keyword=' . $keyword);
    $actions .= ' | <a href="' . $qr_link . '" title="Generate QR Code">QR</a>';
    return $actions;
}

yourls_add_action('html_head', 'qrcode_add_inline_scripts');
function qrcode_add_inline_scripts() {
    if (!yourls_is_admin() || basename($_SERVER['SCRIPT_NAME']) != 'index.php') return;
    $logo_url = qrcode_get_logo_url();
    ?>
    <style>
        .qrcode-preview{display:inline-block;margin-left:10px;vertical-align:middle;cursor:pointer;position:relative;}
        .qrcode-preview canvas{border:1px solid #ddd;border-radius:4px;}
        .qrcode-popup{display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:white;padding:20px;border-radius:8px;box-shadow:0 4px 20px rgba(0,0,0,0.3);z-index:10000;max-width:90%;max-height:90%;}
        .qrcode-popup.active{display:block;}
        .qrcode-overlay{display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:9999;}
        .qrcode-overlay.active{display:block;}
        .qrcode-popup-close{position:absolute;top:10px;right:10px;background:#f44336;color:white;border:none;border-radius:50%;width:30px;height:30px;cursor:pointer;font-size:18px;line-height:1;}
        .qrcode-popup-download{margin-top:15px;padding:10px 20px;background:#4CAF50;color:white;border:none;border-radius:4px;cursor:pointer;font-size:14px;}
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const inlineLogoUrl = "<?php echo addslashes($logo_url); ?>";
        function waitForCanvas(container, cb){
            const check = ()=>{ const c = container.querySelector('canvas'); c?cb(c):requestAnimationFrame(check); };
            requestAnimationFrame(check);
        }
        function overlayLogo(canvas, size){
            if(!inlineLogoUrl) return;
            const ctx = canvas.getContext('2d');
            const img = new Image(); img.crossOrigin='anonymous';
            img.onload = ()=>{
                const ls = Math.floor(size*0.25), pad=6, x=(size-ls)/2, y=(size-ls)/2;
                ctx.fillStyle='#FFF'; ctx.fillRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.strokeStyle='#000'; ctx.lineWidth=2; ctx.strokeRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.drawImage(img,x,y,ls,ls);
                canvas.toDataURL('image/png');
            };
            img.src = inlineLogoUrl + '?t=' + Date.now();
        }
        function generateInlineQR(keyword, shortUrl, containerId, size){
            const el = document.getElementById(containerId); if(!el) return;
            el.innerHTML='';
            new QRCode(el,{text:shortUrl,width:size,height:size,colorDark:"#000",colorLight:"#fff",correctLevel:QRCode.CorrectLevel.H});
            waitForCanvas(el, c=>{ const i=el.querySelector('img'); if(i) i.style.display='none'; overlayLogo(c,size); });
        }
        function showQRPopup(keyword, shortUrl) {
            const overlay = document.getElementById('qrcode-overlay');
            const popup   = document.getElementById('qrcode-popup');
            const content = document.getElementById('qrcode-popup-content');
            overlay.classList.add('active');
            popup.classList.add('active');
            generateInlineQR(keyword, shortUrl, 'qrcode-popup-content', 400);
            document.getElementById('qrcode-popup-download-btn').onclick = () => {
                const canvas = content.querySelector('canvas');
                if (canvas) {
                    const a = document.createElement('a');
                    a.href = canvas.toDataURL('image/png');
                    a.download = 'qrcode-' + keyword + '.png';
                    a.click();
                }
            };
        }
        function closeQRPopup() {
            document.getElementById('qrcode-overlay').classList.remove('active');
            document.getElementById('qrcode-popup').classList.remove('active');
        }
        document.addEventListener('DOMContentLoaded', () => {
            const overlay = document.createElement('div'); overlay.id='qrcode-overlay'; overlay.className='qrcode-overlay'; overlay.onclick=closeQRPopup; document.body.appendChild(overlay);
            const popup   = document.createElement('div'); popup.id='qrcode-popup'; popup.className='qrcode-popup';
            popup.innerHTML = `
                <button class="qrcode-popup-close" onclick="closeQRPopup()">X</button>
                <h3 style="margin-top:0;">QR Code</h3>
                <div id="qrcode-popup-content" style="text-align:center;"></div>
                <button id="qrcode-popup-download-btn" class="qrcode-popup-download">Download QR Code</button>
            `;
            document.body.appendChild(popup);
            document.querySelectorAll('tr[id^="id-"]').forEach(row => {
                const keyword = row.id.replace('id-', '');
                const a = row.querySelector('td.url small a');
                if (!a) return;
                const shortUrl = a.href;
                const id = 'qr-' + keyword;
                const span = document.createElement('span');
                span.className = 'qrcode-preview';
                span.id = id;
                span.title = 'Click to enlarge';
                span.onclick = () => showQRPopup(keyword, shortUrl);
                a.parentNode.appendChild(span);
                generateInlineQR(keyword, shortUrl, id, 60);
            });
        });
    </script>
    <?php
}

yourls_add_action('plugins_loaded', 'qrcode_add_page');
function qrcode_add_page(){
    yourls_register_plugin_page('qrcode','QR Code Generator','qrcode_do_page');
    yourls_register_plugin_page('qrcode_settings','QR Code Settings','qrcode_settings_page');
}

function qrcode_get_logo_url(){
    $file = yourls_get_option(QRCODE_OPTION_NAME);
    return $file ? QRCODE_UPLOAD_URL . '/' . $file : '';
}
function qrcode_save_logo_file($uploaded){
    if($uploaded['error'] !== UPLOAD_ERR_OK) return false;
    $ext = strtolower(pathinfo($uploaded['name'],PATHINFO_EXTENSION));
    if(!in_array($ext,['png','jpg','jpeg','gif'])) return false;
    $name = 'logo.' . $ext;
    $dest = QRCODE_UPLOAD_DIR . '/' . $name;
    if(!move_uploaded_file($uploaded['tmp_name'],$dest)) return false;
    yourls_update_option(QRCODE_OPTION_NAME,$name);
    return true;
}
function qrcode_remove_logo(){
    $file = yourls_get_option(QRCODE_OPTION_NAME);
    if($file && file_exists(QRCODE_UPLOAD_DIR.'/'.$file)) @unlink(QRCODE_UPLOAD_DIR.'/'.$file);
    yourls_delete_option(QRCODE_OPTION_NAME);
}

yourls_add_action('admin_init','qrcode_handle_settings');
function qrcode_handle_settings(){
    if(isset($_POST['qrcode_save_settings'])){
        $updated = false;
        if(!empty($_FILES['qrcode_logo_file']['name'])){
            $ok = qrcode_save_logo_file($_FILES['qrcode_logo_file']);
            if(!$ok){
                yourls_redirect(yourls_admin_url('plugins.php?page=qrcode_settings&status=error&message='.urlencode('Logo upload failed')));
                exit;
            }
            $updated = true;
        }
        if(isset($_POST['qrcode_discord_webhook'])){
            $webhook = trim($_POST['qrcode_discord_webhook']);
            yourls_update_option(QRCODE_DISCORD_WEBHOOK, $webhook);
            $updated = true;
        }
        if($updated){
            yourls_redirect(yourls_admin_url('plugins.php?page=qrcode_settings&status=success&message='.urlencode('Settings saved!')));
            exit;
        }
    }
    if(isset($_POST['qrcode_remove_logo'])){
        qrcode_remove_logo();
        yourls_redirect(yourls_admin_url('plugins.php?page=qrcode_settings&status=success&message='.urlencode('Logo removed.')));
        exit;
    }
}

function qrcode_settings_page(){
    $logo_url = qrcode_get_logo_url();
    $discord_webhook = yourls_get_option(QRCODE_DISCORD_WEBHOOK);
    $status   = $_GET['status'] ?? '';
    $message  = $_GET['message'] ?? '';
    ?>
    <h2>QR Code Settings</h2>
    <div style="max-width:800px;">
        <?php if($message): ?>
            <div style="padding:10px;background:<?=$status==='success'?'#dff0d8':'#f2dede';?>;border:1px solid <?=$status==='success'?'#d6e9c6':'#ebccd1';?>;border-radius:4px;margin-bottom:15px;">
                <?=htmlspecialchars($message);?>
            </div>
        <?php endif; ?>
        <?php if($logo_url): ?>
            <div style="padding:10px;background:#d9edf7;border:1px solid #bce8f1;border-radius:4px;margin-bottom:15px;">
                <strong>Current Logo:</strong> <img src="<?=$logo_url;?>" style="vertical-align:middle;max-height:80px;">
            </div>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <h3>Logo Settings</h3>
            <p>
                <label><strong>Upload Logo (PNG/JPG/GIF, max 2 MB):</strong><br>
                    <input type="file" name="qrcode_logo_file" accept="image/png,image/jpeg,image/gif">
                </label>
            </p>
            <h3 style="margin-top:30px;">Discord Notifications</h3>
            <p>
                <label><strong>Discord Webhook URL:</strong><br>
                    <input type="text" name="qrcode_discord_webhook" value="<?=htmlspecialchars($discord_webhook);?>" style="width:100%;max-width:500px;" placeholder="https://discord.com/api/webhooks/...">
                </label>
                <br><small style="color:#666;">Get your webhook URL from Discord Server Settings → Integrations → Webhooks</small>
            </p>
            <p>
                <input type="submit" name="qrcode_save_settings" value="Save Settings" class="button button-primary">
                <?php if($logo_url): ?>
                    <input type="submit" name="qrcode_remove_logo" value="Remove Logo" class="button" onclick="return confirm('Delete current logo?');">
                <?php endif; ?>
            </p>
        </form>
        <div style="margin-top:30px;padding:15px;background:#e7f3ff;border-left:4px solid #2196F3;border-radius:4px;">
            <h4 style="margin-top:0;">About This Version</h4>
            <p>This is the <strong>API version</strong> that uses qrserver.com to generate QR codes. No additional libraries needed!</p>
        </div>
        <p style="margin-top:20px;"><a href="<?php echo yourls_admin_url('index.php'); ?>" class="button">Back to Admin</a></p>
    </div>
    <?php
}

function qrcode_do_page(){
    if(!isset($_GET['keyword'])){ echo '<p>Error: No keyword.</p>'; return; }
    $keyword = yourls_sanitize_keyword($_GET['keyword']);
    if(!yourls_keyword_is_taken($keyword)){ echo '<p>Error: Short URL not found.</p>'; return; }
    $short_url = yourls_link($keyword);
    
    $discord_webhook = yourls_get_option(QRCODE_DISCORD_WEBHOOK);
    
    echo '<div style="padding:10px;background:#d4edda;border:1px solid #c3e6cb;border-radius:4px;margin:20px 0;">';
    echo '<h4>Status:</h4>';
    echo '<p><strong>Discord webhook configured:</strong> ' . (!empty($discord_webhook) ? 'YES ✓' : 'NO ✗') . '</p>';
    echo '<p><strong>Using:</strong> API version (qrserver.com)</p>';
    echo '<p><strong>GD Library available:</strong> ' . (function_exists('imagecreatefromstring') ? 'YES ✓' : 'NO ✗') . '</p>';
    echo '<p><strong>cURL available:</strong> ' . (function_exists('curl_init') ? 'YES ✓' : 'NO ✗') . '</p>';
    echo '</div>';
    
    if (!empty($discord_webhook)) {
        // Test QR generation first
        $test_qr = qrcode_generate_png_api($short_url, 400);
        
        echo '<div style="padding:10px;background:#fff3cd;border:1px solid #ffc107;border-radius:4px;margin:20px 0;">';
        echo '<h4>QR Code Generation Test:</h4>';
        if ($test_qr) {
            echo '<p style="color:green;">✓ QR code generated successfully (' . strlen($test_qr) . ' bytes)</p>';
        } else {
            echo '<p style="color:red;">✗ QR code generation failed. Check PHP error log for details.</p>';
            echo '<p><strong>Common causes:</strong></p>';
            echo '<ul>';
            echo '<li>GD library not installed</li>';
            echo '<li>Server cannot reach qrserver.com API</li>';
            echo '<li>allow_url_fopen disabled and curl not available</li>';
            echo '</ul>';
        }
        echo '</div>';
        
        // Try sending to Discord
        list($result, $error_msg) = qrcode_send_discord_notification($keyword, $short_url);
        echo '<div style="padding:10px;background:' . ($result ? '#d4edda' : '#f8d7da') . ';border:1px solid ' . ($result ? '#c3e6cb' : '#f5c6cb') . ';border-radius:4px;margin:20px 0;">';
        if ($result) {
            echo '<p><strong>✓ Discord notification sent successfully!</strong></p>';
            echo '<p>Check your Discord channel for the QR code.</p>';
        } else {
            echo '<p><strong>✗ Discord notification failed</strong></p>';
            if ($error_msg) {
                echo '<p style="font-family:monospace;font-size:0.9em;background:#fff;padding:10px;border-radius:4px;margin-top:10px;">Error: ' . htmlspecialchars($error_msg) . '</p>';
            }
        }
        echo '</div>';
    }
    
    qrcode_display_page($keyword,$short_url,300);
}

function qrcode_display_page($keyword,$short_url,$size){
    $logo_url = qrcode_get_logo_url();
    ?>
    <h2>QR Code for: <?=htmlspecialchars($keyword);?></h2>
    <div id="qrcode-page">
        <?php if($logo_url):?>
            <div style="padding:10px;background:#d9edf7;border:1px solid #bce8f1;border-radius:4px;margin-bottom:15px;">
                <strong>Logo:</strong> <img src="<?=$logo_url;?>" style="max-height:60px;vertical-align:middle;">
                <p style="font-size:0.9em;color:#666;margin:8px 0 0;"><em>Note: The logo will appear in the downloaded QR code but not in the preview on screen.</em></p>
            </div>
        <?php endif;?>
        <p><strong>Short URL:</strong> <a href="<?=htmlspecialchars($short_url);?>" target="_blank"><?=htmlspecialchars($short_url);?></a></p>
        <div id="qrcode-container" style="text-align:center;margin:20px 0;padding:20px;background:#f5f5f5;border-radius:8px;">
            <div id="qrcode"></div>
        </div>
        <div style="margin:20px 0;">
            <label for="size-slider"><strong>Size:</strong> </label>
            <input type="range" id="size-slider" min="100" max="500" value="<?=$size;?>" step="10">
            <span id="size-value"><?=$size;?>px</span>
        </div>
        <div style="margin:20px 0;">
            <label>
                <input type="checkbox" id="logo-toggle" <?= $logo_url?'checked':'';?>>
                <strong>Show Logo Overlay</strong>
                <?php if(!$logo_url):?> <span style="color:#999;">(upload a logo in <a href="<?=yourls_admin_url('plugins.php?page=qrcode_settings');?>">settings</a>)</span><?php endif;?>
            </label>
        </div>
        <div style="margin:20px 0;">
            <button id="download-btn" class="button button-primary">Download QR Code</button>
            <a href="<?=yourls_admin_url('plugins.php?page=qrcode_settings');?>" class="button">Settings</a>
            <a href="<?=yourls_admin_url('index.php');?>" class="button">Back to Admin</a>
        </div>
    </div>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const LOGO_URL  = "<?=addslashes($logo_url);?>".trim();
        const SHORT_URL = "<?=addslashes($short_url);?>";
        function waitForCanvas(cb){ const c=()=>{ const x=document.querySelector('#qrcode canvas'); x?cb(x):requestAnimationFrame(c); }; requestAnimationFrame(c); }
        function generateQR(sz,show){ const c=document.getElementById('qrcode'); c.innerHTML='';
            new QRCode(c,{text:SHORT_URL,width:sz,height:sz,colorDark:"#000",colorLight:"#fff",correctLevel:QRCode.CorrectLevel.H});
            waitForCanvas(canvas=>{ const i=c.querySelector('img'); if(i) i.style.display='none'; if(show && LOGO_URL) overlayLogo(canvas,sz); });
        }
        function overlayLogo(canvas,qrSize){ const ctx=canvas.getContext('2d'); const img=new Image(); img.crossOrigin='anonymous';
            img.onload=()=>{ const ls=Math.floor(qrSize*0.25),pad=6,x=(qrSize-ls)/2,y=(qrSize-ls)/2;
                ctx.fillStyle='#FFF'; ctx.fillRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.strokeStyle='#000'; ctx.lineWidth=2; ctx.strokeRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.drawImage(img,x,y,ls,ls); canvas.toDataURL('image/png');
            };
            img.src=LOGO_URL+'?t='+Date.now();
        }
        const init = !!LOGO_URL && document.getElementById('logo-toggle').checked;
        generateQR(<?=$size;?>,init);
        document.getElementById('size-slider').addEventListener('input',e=>{ const s=+e.target.value; document.getElementById('size-value').textContent=s+'px'; generateQR(s,document.getElementById('logo-toggle').checked); });
        document.getElementById('logo-toggle').addEventListener('change',e=>{ generateQR(+document.getElementById('size-slider').value,e.target.checked && !!LOGO_URL); });
        document.getElementById('download-btn').addEventListener('click',()=>{ setTimeout(()=>{ const c=document.querySelector('#qrcode canvas'); if(!c){alert('QR not ready');return;}
            const a=document.createElement('a'); a.href=c.toDataURL('image/png'); a.download='qrcode-<?=htmlspecialchars($keyword);?>.png'; a.click();
        },300); });
    </script>
    <?php
}

yourls_add_filter('api_action_qrcode','qrcode_api_handler');
function qrcode_api_handler(){
    if(!isset($_REQUEST['shorturl'])) return ['statusCode'=>400,'simple'=>'shorturl required'];
    $kw = yourls_sanitize_keyword($_REQUEST['shorturl']);
    if(!yourls_keyword_is_taken($kw)) return ['statusCode'=>404,'simple'=>'Not found'];
    $short = yourls_link($kw);
    $qr    = yourls_admin_url('plugins.php?page=qrcode&keyword='.$kw);
    return ['statusCode'=>200,'simple'=>'Success','qrcode_url'=>$qr,'shorturl'=>$short];
}