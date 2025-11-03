<?php
/*
Plugin Name: QR Code Generator (with file upload)
Plugin URI:  https://git.htbrdd.com/bradley/yourls-qr
Description: Generates QR codes with a logo that the admin uploads.
Version: 1.6.2
Author: Your Name
Author URI: https://bradleycit.com
*/

// ---------------------------------------------------------------------
//  CONSTANTS & HELPERS
// ---------------------------------------------------------------------
define('QRCODE_UPLOAD_DIR', YOURLS_ABSPATH . '/user/yourls-qr-logo');
define('QRCODE_UPLOAD_URL', YOURLS_SITE . '/user/yourls-qr-logo');
define('QRCODE_OPTION_NAME', 'qrcode_logo_file');

// Create upload folder
if (!is_dir(QRCODE_UPLOAD_DIR)) @mkdir(QRCODE_UPLOAD_DIR, 0755, true);

// ---------------------------------------------------------------------
//  ACTION LINKS
// ---------------------------------------------------------------------
yourls_add_filter('action_links', 'qrcode_action_link');
function qrcode_action_link($actions, $keyword) {
    $qr_link = yourls_admin_url('plugins.php?page=qrcode&keyword=' . $keyword);
    $actions .= ' | <a href="' . $qr_link . '" title="Generate QR Code">QR</a>';
    return $actions;
}

// ---------------------------------------------------------------------
//  INLINE PREVIEW + POPUP
// ---------------------------------------------------------------------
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

// ---------------------------------------------------------------------
//  PLUGIN PAGES
// ---------------------------------------------------------------------
yourls_add_action('plugins_loaded', 'qrcode_add_page');
function qrcode_add_page(){
    yourls_register_plugin_page('qrcode','QR Code Generator','qrcode_do_page');
    yourls_register_plugin_page('qrcode_settings','QR Code Settings','qrcode_settings_page');
}

// ---------------------------------------------------------------------
//  LOGO – DB + FILESYSTEM
// ---------------------------------------------------------------------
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

// ---------------------------------------------------------------------
//  SETTINGS HANDLER
// ---------------------------------------------------------------------
yourls_add_action('admin_init','qrcode_handle_settings');
function qrcode_handle_settings(){
    if(isset($_POST['qrcode_save_settings']) && !empty($_FILES['qrcode_logo_file']['name'])){
        $ok = qrcode_save_logo_file($_FILES['qrcode_logo_file']);
        $msg = $ok ? 'Logo uploaded successfully!' : 'Upload failed – check file type / size.';
        $status = $ok ? 'success' : 'error';
        yourls_redirect(yourls_admin_url('plugins.php?page=qrcode_settings&status='.$status.'&message='.urlencode($msg)));
        exit;
    }
    if(isset($_POST['qrcode_remove_logo'])){
        qrcode_remove_logo();
        yourls_redirect(yourls_admin_url('plugins.php?page=qrcode_settings&status=success&message='.urlencode('Logo removed.')));
        exit;
    }
}

// ---------------------------------------------------------------------
//  SETTINGS PAGE
// ---------------------------------------------------------------------
function qrcode_settings_page(){
    $logo_url = qrcode_get_logo_url();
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
            <p>
                <label><strong>Upload Logo (PNG/JPG/GIF, max 2 MB):</strong><br>
                    <input type="file" name="qrcode_logo_file" accept="image/png,image/jpeg,image/gif" required>
                </label>
            </p>
            <p>
                <input type="submit" name="qrcode_save_settings" value="Upload Logo" class="button button-primary">
                <?php if($logo_url): ?>
                    <input type="submit" name="qrcode_remove_logo" value="Remove Logo" class="button" onclick="return confirm('Delete current logo?');">
                <?php endif; ?>
            </p>
        </form>

        <div style="margin-top:30px;padding:15px;background:#e7f3ff;border-left:4px solid #2196F3;border-radius:4px;">
            <h4 style="margin-top:0;">Tips</h4>
            <ul style="margin-bottom:0;">
                <li>Square image (200 × 200 px or larger) works best.</li>
                <li>Transparent PNG gives the cleanest result.</li>
                <li>Keep the logo simple – too much detail hurts scan reliability.</li>
            </ul>
        </div>
        <p style="margin-top:20px;"><a href="<?php echo yourls_admin_url('index.php'); ?>" class="button">Back to Admin</a></p>
    </div>
    <?php
}

// ---------------------------------------------------------------------
//  MAIN QR PAGE – WITH NEW NOTE
// ---------------------------------------------------------------------
function qrcode_do_page(){
    if(!isset($_GET['keyword'])){ echo '<p>Error: No keyword.</p>'; return; }
    $keyword = yourls_sanitize_keyword($_GET['keyword']);
    if(!yourls_keyword_is_taken($keyword)){ echo '<p>Error: Short URL not found.</p>'; return; }
    $short_url = yourls_link($keyword);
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
                <!-- NEW LINE ADDED BELOW -->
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

        <details style="margin-top:20px;font-size:0.9em;color:#666;">
            <summary>Debug Log</summary>
            <pre id="debug-log" style="background:#f9f9f9;padding:10px;border:1px solid #ddd;max-height:200px;overflow:auto;"></pre>
        </details>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const LOGO_URL  = "<?=addslashes($logo_url);?>".trim();
        const SHORT_URL = "<?=addslashes($short_url);?>";
        function log(m){ console.log('[QR]',m); const e=document.getElementById('debug-log'); if(e) e.textContent+=m+"\n"; }
        function waitForCanvas(cb){ const c=()=>{ const x=document.querySelector('#qrcode canvas'); x?cb(x):requestAnimationFrame(c); }; requestAnimationFrame(c); }
        function generateQR(sz,show){ const c=document.getElementById('qrcode'); c.innerHTML=''; log(`Generate ${sz}px, logo=${show}`);
            new QRCode(c,{text:SHORT_URL,width:sz,height:sz,colorDark:"#000",colorLight:"#fff",correctLevel:QRCode.CorrectLevel.H});
            waitForCanvas(canvas=>{ const i=c.querySelector('img'); if(i) i.style.display='none'; if(show && LOGO_URL) overlayLogo(canvas,sz); else log('Logo skipped'); });
        }
        function overlayLogo(canvas,qrSize){ log(`Overlay ${LOGO_URL}`); const ctx=canvas.getContext('2d'); const img=new Image(); img.crossOrigin='anonymous';
            img.onload=()=>{ const ls=Math.floor(qrSize*0.25),pad=6,x=(qrSize-ls)/2,y=(qrSize-ls)/2;
                ctx.fillStyle='#FFF'; ctx.fillRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.strokeStyle='#000'; ctx.lineWidth=2; ctx.strokeRect(x-pad,y-pad,ls+pad*2,ls+pad*2);
                ctx.drawImage(img,x,y,ls,ls); canvas.toDataURL('image/png'); log('Logo drawn');
            };
            img.onerror=()=>{ log('Logo load failed'); };
            img.src=LOGO_URL+'?t='+Date.now();
        }
        const init = !!LOGO_URL && document.getElementById('logo-toggle').checked;
        generateQR(<?=$size;?>,init);
        document.getElementById('size-slider').addEventListener('input',e=>{ const s=+e.target.value; document.getElementById('size-value').textContent=s+'px'; generateQR(s,document.getElementById('logo-toggle').checked); });
        document.getElementById('logo-toggle').addEventListener('change',e=>{ generateQR(+document.getElementById('size-slider').value,e.target.checked && !!LOGO_URL); });
        document.getElementById('download-btn').addEventListener('click',()=>{ setTimeout(()=>{ const c=document.querySelector('#qrcode canvas'); if(!c){alert('QR not ready');return;}
            const a=document.createElement('a'); a.href=c.toDataURL('image/png'); a.download='qrcode-<?=htmlspecialchars($keyword);?>.png'; a.click(); log('Download');
        },300); });
    </script>
    <?php
}

// ---------------------------------------------------------------------
//  API
// ---------------------------------------------------------------------
yourls_add_filter('api_action_qrcode','qrcode_api_handler');
function qrcode_api_handler(){
    if(!isset($_REQUEST['shorturl'])) return ['statusCode'=>400,'simple'=>'shorturl required'];
    $kw = yourls_sanitize_keyword($_REQUEST['shorturl']);
    if(!yourls_keyword_is_taken($kw)) return ['statusCode'=>404,'simple'=>'Not found'];
    $short = yourls_link($kw);
    $qr    = yourls_admin_url('plugins.php?page=qrcode&keyword='.$kw);
    return ['statusCode'=>200,'simple'=>'Success','qrcode_url'=>$qr,'shorturl'=>$short];
}