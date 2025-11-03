<?php
/*
Plugin Name: QR Code Generator
Plugin URI: https://git.htbrdd.com/bradley/yourls-qr
Description: Generates QR codes for shortened URLs with logo overlay support
Version: 1.5
Author: Your Name
Author URI: https://bradleycit.com
*/
// No direct call
if( !defined( 'YOURLS_ABSPATH' ) ) die();

// ---------------------------------------------------------------------
//  ACTION LINKS
// ---------------------------------------------------------------------
yourls_add_filter( 'action_links', 'qrcode_action_link' );
function qrcode_action_link( $actions, $keyword, $url, $ip, $clicks, $timestamp ) {
    $qr_link = yourls_admin_url( 'plugins.php?page=qrcode&keyword=' . $keyword );
    $actions .= ' | <a href="' . $qr_link . '" title="Generate QR Code">QR</a>';
    return $actions;
}

// ---------------------------------------------------------------------
//  INLINE PREVIEW (admin table)
// ---------------------------------------------------------------------
yourls_add_action( 'html_head', 'qrcode_add_inline_scripts' );
function qrcode_add_inline_scripts() {
    if( !yourls_is_admin() || basename( $_SERVER['SCRIPT_NAME'] ) != 'index.php' ) return;

    $logo_url = qrcode_get_logo_url();
    ?>
    <style>
        .qrcode-preview {display:inline-block;margin-left:10px;vertical-align:middle;cursor:pointer;position:relative;}
        .qrcode-preview canvas {border:1px solid #ddd;border-radius:4px;}
        .qrcode-popup {display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:white;padding:20px;border-radius:8px;box-shadow:0 4px 20px rgba(0,0,0,0.3);z-index:10000;max-width:90%;max-height:90%;}
        .qrcode-popup.active {display:block;}
        .qrcode-overlay {display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:9999;}
        .qrcode-overlay.active {display:block;}
        .qrcode-popup-close {position:absolute;top:10px;right:10px;background:#f44336;color:white;border:none;border-radius:50%;width:30px;height:30px;cursor:pointer;font-size:18px;line-height:1;}
        .qrcode-popup-download {margin-top:15px;padding:10px 20px;background:#4CAF50;color:white;border:none;border-radius:4px;cursor:pointer;font-size:14px;}
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const inlineLogoUrl = "<?php echo addslashes( $logo_url ); ?>";

        // ----- wait for canvas -------------------------------------------------
        function waitForCanvas(container, callback) {
            const check = () => {
                const canvas = container.querySelector('canvas');
                if (canvas) callback(canvas);
                else requestAnimationFrame(check);
            };
            requestAnimationFrame(check);
        }

        // ----- overlay logo ----------------------------------------------------
        function overlayLogo(canvas, qrSize) {
            if (!inlineLogoUrl) return;
            const ctx = canvas.getContext('2d');
            const logo = new Image();
            logo.crossOrigin = "anonymous";

            logo.onload = () => {
                const logoSize = Math.floor(qrSize * 0.25);
                const pad = 6;
                const x = (qrSize - logoSize) / 2;
                const y = (qrSize - logoSize) / 2;

                ctx.fillStyle   = '#FFFFFF';
                ctx.fillRect(x-pad, y-pad, logoSize+pad*2, logoSize+pad*2);
                ctx.strokeStyle = '#000000';
                ctx.lineWidth   = 2;
                ctx.strokeRect(x-pad, y-pad, logoSize+pad*2, logoSize+pad*2);
                ctx.drawImage(logo, x, y, logoSize, logoSize);

                // Force repaint
                canvas.toDataURL('image/png');
            };
            logo.src = inlineLogoUrl + '?t=' + Date.now();
        }

        // ----- generate inline QR ---------------------------------------------
        function generateInlineQR(keyword, shortUrl, containerId, size) {
            const container = document.getElementById(containerId);
            if (!container) return;
            container.innerHTML = '';

            new QRCode(container, {
                text: shortUrl,
                width: size, height: size,
                colorDark: "#000000", colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.H
            });

            waitForCanvas(container, canvas => {
                const img = container.querySelector('img');
                if (img) img.style.display = 'none';
                overlayLogo(canvas, size);
            });
        }

        // ----- popup -----------------------------------------------------------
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

        // ----- init ------------------------------------------------------------
        document.addEventListener('DOMContentLoaded', () => {
            // overlay + popup
            const overlay = document.createElement('div'); overlay.id='qrcode-overlay'; overlay.className='qrcode-overlay'; overlay.onclick=closeQRPopup; document.body.appendChild(overlay);
            const popup   = document.createElement('div'); popup.id='qrcode-popup'; popup.className='qrcode-popup';
            popup.innerHTML = '<button class="qrcode-popup-close" onclick="closeQRPopup()">X</button><h3 style="margin-top:0;">QR Code</h3><div id="qrcode-popup-content" style="text-align:center;"></div><button id="qrcode-popup-download-btn" class="qrcode-popup-download">Download QR Code</button>';
            document.body.appendChild(popup);

            // table rows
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

// ---------------------------------------------------------------------
//  PLUGIN PAGES
// ---------------------------------------------------------------------
yourls_add_action( 'plugins_loaded', 'qrcode_add_page' );
function qrcode_add_page() {
    yourls_register_plugin_page( 'qrcode', 'QR Code Generator', 'qrcode_do_page' );
    yourls_register_plugin_page( 'qrcode_settings', 'QR Code Settings', 'qrcode_settings_page' );
}

// ---------------------------------------------------------------------
//  LOGO URL (DB)
// ---------------------------------------------------------------------
function qrcode_get_logo_url() {
    global $ydb; $table = YOURLS_DB_TABLE_OPTIONS; $opt = 'qrcode_logo_url';
    try {
        $res = $ydb->fetchOne("SELECT option_value FROM `$table` WHERE option_name = :opt LIMIT 1", [':opt'=>$opt]);
        return is_array($res) ? reset($res) : ($res ?? '');
    } catch(Exception $e) { error_log('QR Get Error: '.$e->getMessage()); return ''; }
}
function qrcode_save_logo_url($url) {
    global $ydb; $table = YOURLS_DB_TABLE_OPTIONS; $opt = 'qrcode_logo_url';
    try {
        $ydb->fetchAffected("DELETE FROM `$table` WHERE option_name = :opt", [':opt'=>$opt]);
        if (!empty($url)) $ydb->fetchAffected("INSERT INTO `$table` (option_name,option_value) VALUES (:opt,:val)", [':opt'=>$opt,':val'=>$url]);
        return true;
    } catch(Exception $e) { error_log('QR Save Error: '.$e->getMessage()); return false; }
}

// ---------------------------------------------------------------------
//  SETTINGS HANDLER
// ---------------------------------------------------------------------
yourls_add_action( 'admin_init', 'qrcode_handle_settings' );
function qrcode_handle_settings() {
    if (!isset($_POST['qrcode_save_settings']) || !isset($_POST['qrcode_logo_url'])) return;
    $url = trim($_POST['qrcode_logo_url']);
    qrcode_save_logo_url($url);
    $msg = $url ? (filter_var($url,FILTER_VALIDATE_URL) ? 'Logo URL saved' : 'URL saved (may be invalid)') : 'Logo URL cleared.';
    yourls_redirect(yourls_admin_url('plugins.php?page=qrcode_settings&saved=1&message='.urlencode($msg)));
    exit;
}

// ---------------------------------------------------------------------
//  SETTINGS PAGE
// ---------------------------------------------------------------------
function qrcode_settings_page() {
    $logo_url = qrcode_get_logo_url(); $msg = $_GET['message'] ?? '';
    echo '<div style="padding:10px;background:#fff3cd;border:1px solid #ffc107;border-radius:4px;margin-bottom:15px;"><strong>Debug:</strong><br>DB URL: '.htmlspecialchars($logo_url).'</div>';
    ?>
    <h2>QR Code Settings</h2>
    <div style="max-width:800px;">
        <?php if($msg): ?><div style="padding:10px;background:#dff0d8;border:1px solid #d6e9c6;border-radius:4px;margin-bottom:15px;"><?php echo htmlspecialchars($msg);?></div><?php endif;?>
        <?php if($logo_url): ?><div style="padding:10px;background:#d9edf7;border:1px solid #bce8f1;border-radius:4px;margin-bottom:15px;"><strong>Current Logo:</strong> <?php echo htmlspecialchars($logo_url);?></div><?php endif;?>
        <h3>Logo Overlay</h3>
        <form method="post">
            <p><label><strong>Logo Image URL:</strong><br>
                <input type="text" name="qrcode_logo_url" id="qrcode_logo_url" value="<?php echo htmlspecialchars($logo_url);?>" style="width:100%;max-width:600px;padding:8px;" placeholder="https://example.com/logo.png">
            </label></p>
            <?php if($logo_url): ?>
                <div style="margin:20px 0;padding:20px;background:#f5f5f5;border-radius:8px;">
                    <h4>Preview:</h4>
                    <img src="<?php echo htmlspecialchars($logo_url);?>" style="max-width:200px;max-height:200px;border:1px solid #ddd;padding:10px;background:white;" onerror="this.style.display='none';this.nextElementSibling.style.display='block';">
                    <p style="display:none;color:#d00;">Unable to load image.</p>
                </div>
            <?php endif;?>
            <p>
                <input type="submit" name="qrcode_save_settings" value="Save Settings" class="button button-primary">
                <?php if($logo_url): ?><button type="button" class="button" onclick="document.getElementById('qrcode_logo_url').value='';this.form.submit();">Clear Logo</button><?php endif;?>
            </p>
        </form>
        <div style="margin-top:30px;padding:15px;background:#e7f3ff;border-left:4px solid #2196F3;border-radius:4px;">
            <h4 style="margin-top:0;">Tips:</h4>
            <ul style="margin-bottom:0;">
                <li>Use a square image with transparent background</li>
                <li>Host on the same domain to avoid CORS</li>
                <li>Keep logo simple for reliable scanning</li>
            </ul>
        </div>
        <p style="margin-top:20px;"><a href="<?php echo yourls_admin_url('index.php');?>" class="button">Back to Admin</a></p>
    </div>
    <?php
}

// ---------------------------------------------------------------------
//  MAIN QR PAGE
// ---------------------------------------------------------------------
function qrcode_do_page() {
    if (!isset($_GET['keyword'])) { echo '<p>Error: No keyword.</p>'; return; }
    $keyword = yourls_sanitize_keyword($_GET['keyword']);
    if (!yourls_keyword_is_taken($keyword)) { echo '<p>Error: Short URL not found.</p>'; return; }
    $short_url = yourls_link($keyword);
    qrcode_display_page($keyword, $short_url, 300);
}

// ---------------------------------------------------------------------
//  DISPLAY PAGE (final fixed version)
// ---------------------------------------------------------------------
function qrcode_display_page( $keyword, $short_url, $size ) {
    $logo_url = qrcode_get_logo_url();
    ?>
    <h2>QR Code for: <?php echo htmlspecialchars($keyword);?></h2>
    <div id="qrcode-page">
        <?php if($logo_url):?>
            <div style="padding:10px;background:#d9edf7;border:1px solid #bce8f1;border-radius:4px;margin-bottom:15px;">
                <strong>Logo URL:</strong> <?php echo htmlspecialchars($logo_url);?>
            </div>
        <?php endif;?>
        <p><strong>Short URL:</strong> <a href="<?php echo htmlspecialchars($short_url);?>" target="_blank"><?php echo htmlspecialchars($short_url);?></a></p>

        <div id="qrcode-container" style="text-align:center;margin:20px 0;padding:20px;background:#f5f5f5;border-radius:8px;">
            <div id="qrcode"></div>
        </div>

        <div style="margin:20px 0;">
            <label for="size-slider"><strong>Size:</strong> </label>
            <input type="range" id="size-slider" min="100" max="500" value="<?php echo $size;?>" step="10">
            <span id="size-value"><?php echo $size;?>px</span>
        </div>

        <div style="margin:20px 0;">
            <label>
                <input type="checkbox" id="logo-toggle" <?php echo $logo_url?'checked':'';?>>
                <strong>Show Logo Overlay</strong>
                <?php if(!$logo_url):?> <span style="color:#999;">(add logo in <a href="<?php echo yourls_admin_url('plugins.php?page=qrcode_settings');?>">settings</a>)</span><?php endif;?>
            </label>
        </div>

        <div style="margin:20px 0;">
            <button id="download-btn" class="button button-primary">Download QR Code</button>
            <a href="<?php echo yourls_admin_url('plugins.php?page=qrcode_settings');?>" class="button">Settings</a>
            <a href="<?php echo yourls_admin_url('index.php');?>" class="button">Back to Admin</a>
        </div>

        <!-- Debug (optional) -->
        <details style="margin-top:20px;font-size:0.9em;color:#666;">
            <summary>Debug Log</summary>
            <pre id="debug-log" style="background:#f9f9f9;padding:10px;border:1px solid #ddd;max-height:200px;overflow:auto;"></pre>
        </details>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const LOGO_URL   = "<?php echo addslashes($logo_url);?>".trim();
        const SHORT_URL  = "<?php echo addslashes($short_url);?>";
        let qrInstance   = null;

        function log(msg){ console.log('[QR]',msg); const el=document.getElementById('debug-log'); if(el) el.textContent+=msg+"\n"; }

        function waitForCanvas(callback){
            const check=()=>{ const c=document.querySelector('#qrcode canvas'); c?callback(c):requestAnimationFrame(check); };
            requestAnimationFrame(check);
        }

        function generateQR(size, showLogo){
            const container=document.getElementById('qrcode');
            container.innerHTML=''; log(`Generate ${size}px, logo=${showLogo}`);
            qrInstance = new QRCode(container, {text:SHORT_URL,width:size,height:size,colorDark:"#000",colorLight:"#fff",correctLevel:QRCode.CorrectLevel.H});
            waitForCanvas(canvas=>{
                const img=container.querySelector('img'); if(img) img.style.display='none';
                if(showLogo && LOGO_URL) overlayLogo(canvas,size);
                else log('Logo skipped');
            });
        }

        function overlayLogo(canvas, qrSize){
            log(`Overlay ${LOGO_URL}`);
            const ctx=canvas.getContext('2d');
            const logo=new Image(); logo.crossOrigin="anonymous";
            logo.onload=()=>{
                const ls=Math.floor(qrSize*0.25), pad=6, x=(qrSize-ls)/2, y=(qrSize-ls)/2;
                ctx.fillStyle='#FFF'; ctx.fillRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.strokeStyle='#000'; ctx.lineWidth=2; ctx.strokeRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.drawImage(logo,x,y,ls,ls);
                canvas.toDataURL('image/png'); // force repaint
                log('Logo drawn');
            };
            logo.onerror=()=>{ log('Logo load failed'); };
            logo.src=LOGO_URL+'?t='+Date.now();
        }

        const initShow = !!LOGO_URL && document.getElementById('logo-toggle').checked;
        generateQR(<?php echo $size;?>, initShow);

        document.getElementById('size-slider').addEventListener('input',e=>{
            const sz=parseInt(e.target.value,10);
            document.getElementById('size-value').textContent=sz+'px';
            generateQR(sz, document.getElementById('logo-toggle').checked);
        });

        document.getElementById('logo-toggle').addEventListener('change',e=>{
            generateQR(parseInt(document.getElementById('size-slider').value,10), e.target.checked && !!LOGO_URL);
        });

        document.getElementById('download-btn').addEventListener('click',()=>{
            setTimeout(()=>{
                const canvas=document.querySelector('#qrcode canvas');
                if(!canvas){ alert('QR not ready'); return; }
                const a=document.createElement('a');
                a.href=canvas.toDataURL('image/png');
                a.download='qrcode-<?php echo htmlspecialchars($keyword);?>.png';
                a.click();
                log('Download');
            },300);
        });
    </script>
    <?php
}

// ---------------------------------------------------------------------
//  API
// ---------------------------------------------------------------------
yourls_add_filter( 'api_action_qrcode', 'qrcode_api_handler' );
function qrcode_api_handler() {
    if(!isset($_REQUEST['shorturl'])) return ['statusCode'=>400,'simple'=>'shorturl required'];
    $kw = yourls_sanitize_keyword($_REQUEST['shorturl']);
    if(!yourls_keyword_is_taken($kw)) return ['statusCode'=>404,'simple'=>'Not found'];
    $short = yourls_link($kw);
    $qr    = yourls_admin_url('plugins.php?page=qrcode&keyword='.$kw);
    return ['statusCode'=>200,'simple'=>'Success','qrcode_url'=>$qr,'shorturl'=>$short];
}