# yourls-qr

# YOURLS QR Code Generator Plugin

**Generate beautiful, logo-branded QR codes for your shortened URLs — with file upload, live preview, popup, and instant download.**

---

![Plugin Demo](https://i.imgur.com/dwbUMap.png)  
*Example QR with logo overlay (download only)*

---

## Features

| Feature | Description |
|-------|-----------|
| **File Upload Logo** | Upload PNG/JPG/GIF directly — no external URLs, no CORS issues |
| **Inline Preview** | Tiny 60px QR next to each short URL in the admin list |
| **Click-to-Enlarge Popup** | Click any QR → full 400px popup with download |
| **Full-Size QR Page** | Dedicated page with size slider (100–500px) |
| **Logo Toggle** | Turn logo overlay on/off in real time |
| **Download with Logo** | Downloaded PNG **always includes logo** (even if hidden on screen) |
| **Clear Note** | “Logo appears in download, not on screen” — avoids confusion |
| **No External Dependencies** | Uses `qrcode.js` via CDN (lightweight, reliable) |

---

## Installation

1. **Download** the plugin file:
   ```bash
   wget https://raw.githubusercontent.com/yourname/yourls-qr/main/qrcode-generator.php
   ```

2. **Place** it in your YOURLS `user/plugins/` directory:
   ```bash
   mv qrcode-generator.php /path/to/yourls/user/plugins/
   ```

3. **Activate** the plugin in YOURLS Admin → **Plugins** page.

---

## Usage

### 1. Upload a Logo
- Go to **Admin → Plugins → QR Code Settings**
- Upload a **square PNG (recommended)** or JPG/GIF
- Click **Upload Logo**

> **Tip**: Use a transparent PNG for best results.

---

### 2. View QR Codes

#### In the URL List (Admin Dashboard)
- Each short URL now shows a **tiny QR icon**
- **Click it** → full-size popup with download

#### Dedicated QR Page
- Click **"QR"** in the action links
- Adjust size with the slider
- Toggle logo on/off
- Click **Download QR Code**

> **Note**: The logo **only appears in downloaded files**, not in the live preview.

---

## Screenshots

| Admin List | Popup | Full Page |
|------------|-------|-----------|
| ![Admin List](https://via.placeholder.com/600x200?text=Admin+List+with+QR) | ![Popup](https://via.placeholder.com/400x500?text=QR+Popup) | ![Full Page](https://via.placeholder.com/600x500?text=Full+QR+Page) |

---

## API Support

```bash
GET /yourls-api.php?action=qrcode&shorturl=abc123
```

**Response:**
```json
{
  "statusCode": 200,
  "simple": "Success",
  "qrcode_url": "https://yoursite.com/admin/plugins.php?page=qrcode&keyword=abc123",
  "shorturl": "https://yoursite.com/abc123"
}
```

---

## Folder Structure

```
user/plugins/qrcode-generator/
├── qrcode-generator.php     ← this plugin
└── yourls-qr-logo/          ← auto-created: stores uploaded logo
    └── logo.png
```

---

## Requirements

- YOURLS 1.8+
- PHP 7.4+
- Write permissions on `user/plugins/` and `user/yourls-qr-logo/`

---

## Changelog

| Version | Changes |
|--------|--------|
| `1.6.2` | Added note: logo in download only |
| `1.6.1` | Restored full popup functionality |
| `1.6.0` | Switched to **file upload** (no more URLs) |
| `1.5.0` | Initial release with URL-based logo |

---

## Contributing

1. Fork it
2. Create your feature branch (`git checkout -b feature/amazing`)
3. Commit (`git commit -m 'Add amazing feature'`)
4. Push (`git push origin feature/amazing`)
5. Open a Pull Request

---

## License

**MIT License** — Free for personal and commercial use.

```
MIT License

Copyright (c) 2025 Your Name

Permission is hereby granted, free of charge...
```

---

## Credits

- Built with [qrcode.js](https://github.com/davidshimjs/qrcodejs)
- Made for [YOURLS](https://yourls.org) — *Your Own URL Shortener*

---

**Star this repo if you like it!**  
[Report issues](https://github.com/yourname/yourls-qr/issues) | [Fork on GitHub](https://github.com/yourname/yourls-qr)

---

> **"Short links. Big impact. Beautiful QRs."**