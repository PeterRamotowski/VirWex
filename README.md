# VirWex - Virus Web Scanner

VirWex is a web virus scanning application built on Symfony that provides multiple scanning engines and a simple web interface for detecting malicious files.

## Features

- **Web-based interface**: Clean and intuitive UI for scanning files and viewing results
- **Multiple Scanning Engines**:
  - **phpMussel**: Signature-based scanning with ClamAV signatures integration
  - **AMWScan (PHP-Antimalware-Scanner)**: Malware detection using heuristic analysis
  - **scr34m PHP Malware Scanner**: Specialized PHP malware detection
  - **ClamAV**: Industry-standard antivirus engine with real-time updates
  - **PHP Malware Finder**: YARA-based PHP malware detection
  - **YARA-X + YARA-Forge Core**: Rust-based YARA engine with curated YARA-Forge Core rules
  - **Trivy**: Secret and vulnerability detection for uploaded files and archives
  - **Document Analyzer (Office/PDF)**: Office VBA macro detection (`oletools`/`mraptor`) and PDF active-content heuristics
  - **MalwareBazaar (SHA-256, opt-in)**: Hash-only lookup against abuse.ch (`ENABLE_MALWAREBAZAAR=true` + `MALWAREBAZAAR_AUTH_KEY`)
  - **VirusTotal (SHA-256, opt-in)**: Hash-only lookup against VirusTotal API v3 (`VIRUSTOTAL_API_KEY`)

- **Asynchronous processing**: Queue-based scanning using Symfony Messenger and Redis for handling multiple concurrent scans
- **Real-time monitoring**: Live status updates via Server-Sent Events (SSE) with automatic AJAX polling fallback
- **SHA-256 deduplication & report export**: Caches recent results by file SHA-256 hash and supports downloading reports in JSON and SARIF 2.1.0 formats
- **Security hardening**: Zip-Slip/symlink protection for archive scanning, sliding-window rate limiting on uploads, and orphaned temp-file cleanup (`bin/console scanner:cleanup-temp`)
- **Multilingual support**: Available in English, Spanish, French, Polish, German, and Dutch
- **Docker containerization**: Complete containerized environment with separate services for performance

## Screenshots

<img width="30%" height="auto" align="top" alt="Initial view" src="https://github.com/user-attachments/assets/9902089c-91ec-4ba2-8b9c-1dd1b5bd09ea" />
<img width="30%" height="auto" align="top" alt="Scanning in progress" src="https://github.com/user-attachments/assets/e96bc646-68e3-42be-bc6a-399eef9ca760" />
<img width="30%" height="auto" align="top" alt="Report with threats details" src="https://github.com/user-attachments/assets/8eac1886-fe1b-4086-a135-025d8302c5b2" />

## System Requirements

- **PHP**: >= 8.2
- **Docker** and **Docker Compose**

## Installation

### Quick Start

1. **Clone and navigate to the project**:
   ```bash
   cd /path/to/virwex
   ```

2. **Set up the environment**:
   ```bash
   make setup
   ```
   This will make scripts executable and run the initial setup.

3. **Build Docker images**:
   ```bash
   make build
   ```

4. **Start the application**:
   ```bash
   make up
   ```

5. **Update malware signatures**:
   ```bash
   make update-db
   ```

The application will be available at `http://localhost:1310` (or your configured host).

## Usage

### Web Interface

Simply navigate to the application URL and:
1. Upload a file or select files to scan
2. Choose specific scanners or use all available ones
3. Click the "Init scan" button
4. View detailed threat detection results

### Command Line

#### Start Services

```bash
make up          # Start all services
make down        # Stop all services
make restart     # Restart services
```

## Docker Compose Services

The application runs the following services:

- **app**: Main Symfony application container (PHP 8.3 with FPM)
- **nginx**: Nginx web server (port 1310)
- **clamav**: ClamAV daemon for signature-based scanning with health checks
- **redis**: Message queue and caching service
- **worker**: Background worker processes for asynchronous scanning

## Architecture

### Asynchronous scanning flow

1. File upload - temporary storage (rate-limited, SHA-256 hashed for deduplication)
2. Scan request queued via Symfony Messenger
3. Background workers process scans in parallel
4. Real-time status updates via Server-Sent Events (SSE) with AJAX polling fallback
5. Results aggregated, displayed, and exportable as JSON or SARIF 2.1.0

### Optional Hash-Lookup Scanners

To enable privacy-preserving (hash-only, no file uploads) external lookups, configure `.env`:

```env
ENABLE_MALWAREBAZAAR=true
MALWAREBAZAAR_AUTH_KEY=your_abuse_ch_auth_key
VIRUSTOTAL_API_KEY=your_virustotal_api_key
```

## Troubleshooting

### Scanners not available

Check scanner availability and status:
```bash
make check-scanners
```

View logs for errors:
```bash
make logs
```

### Performance tuning

- Adjust worker replica count in `docker-compose.yml`

## Supported languages

- English (en)
- Spanish (es)
- French (fr)
- Polish (pl)
- German (de)
- Dutch (nl)

## License

GNU 2.0 License. See LICENSE file for details.

## Support

For issues, questions, or contributions, please submit an issue through the project's issue tracker.
