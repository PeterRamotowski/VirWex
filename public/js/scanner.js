let statusCheckInterval = null;
let statusEventSource = null;

const ViewState = {
    IDLE: 'idle',
    LOADING: 'loading',
    STATUS_CHECK: 'status-check',
    RESULTS: 'results'
};

const trans = window.translations || {};

function t(key, defaultValue = '') {
    return trans[key] || defaultValue;
}

function setViewState(state) {
    const loading = document.getElementById('loading');
    const status = document.getElementById('scan-status');
    const results = document.getElementById('results');

    [loading, status, results].forEach(el => {
        el.classList.remove('active');
    });

    switch (state) {
        case ViewState.LOADING:
            loading.classList.add('active');
            break;
        case ViewState.STATUS_CHECK:
            loading.classList.add('active');
            status.classList.add('active');
            break;
        case ViewState.RESULTS:
            results.classList.add('active');
            break;
        case ViewState.IDLE:
        default:
            // All hidden
            break;
    }
}

document.addEventListener('DOMContentLoaded', function () {
    loadScannerStatus();
    setViewState(ViewState.IDLE);

    const fileForm = document.getElementById('file-form');
    if (fileForm) {
        fileForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(this);

            scanRequest('/scanner/scan-file', formData);
        });
    }
});

function loadScannerStatus() {
    fetch('/scanner/status')
        .then(response => response.json())
        .then(data => {
            const statusList = document.getElementById('scanner-status-list');
            statusList.innerHTML = '';

            data.scanners.forEach(scanner => {
                const statusItem = document.createElement('div');
                statusItem.className = `status-item ${scanner.available ? 'status-available' : 'status-unavailable'}`;
                statusItem.innerHTML = `
                    <strong>${scanner.name}</strong> -
                    ${t('scanner.version', 'Version')}: ${scanner.version} -
                    ${t('scanner.status', 'Status')}: ${scanner.available ? t('scanner.available', 'Available') : t('scanner.unavailable', 'Unavailable')}
                `;
                statusList.appendChild(statusItem);
            });
        })
        .catch(error => {
            console.error(t('error.loading_scanner_status', 'Error loading scanner status:'), error);
        });
}

function scanRequest(url, formData) {
    setViewState(ViewState.LOADING);

    fetch(url, {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(data => {
            displayResults(data);
        })
        .catch(error => {
            setViewState(ViewState.RESULTS);
            console.error(t('error.general', 'Error:'), error);
            alert(t('error.scan_occurred', 'An error occurred during scanning: ') + error.message);
        });
}

function displayResults(data) {
    const contentDiv = document.getElementById('results-content');

    if (data.error) {
        setViewState(ViewState.RESULTS);
        let errorHtml = `<div class="alert alert-danger"><h4>${t('error.title', 'Error')}: ${data.error}</h4>`;

        if (data.errors && Array.isArray(data.errors)) {
            errorHtml += '<ul>';
            data.errors.forEach(error => {
                errorHtml += `<li>${error}</li>`;
            });
            errorHtml += '</ul>';
        }

        errorHtml += '</div>';
        contentDiv.innerHTML = errorHtml;
    } else if (data.scan_id && ['queued', 'processing'].includes(data.status)) {
        startAutoStatusCheck(data.scan_id);
    } else if (data.results) {
        setViewState(ViewState.RESULTS);
        contentDiv.innerHTML = '';

        if (data.scan_id) {
            const exportBar = document.createElement('div');
            exportBar.className = 'export-actions';
            exportBar.style.marginBottom = '12px';
            exportBar.innerHTML = `
                <a class="export-btn" href="/scanner/status/${encodeURIComponent(data.scan_id)}/export/json" download>Export JSON</a>
                &nbsp;|&nbsp;
                <a class="export-btn" href="/scanner/status/${encodeURIComponent(data.scan_id)}/export/sarif" download>Export SARIF</a>
            `;
            contentDiv.appendChild(exportBar);
        }

        Object.entries(data.results).forEach(([target, results]) => {
            const groupedResults = groupResultsByFile(results);
            Object.entries(groupedResults).forEach(([filePath, fileResults]) => {
                contentDiv.appendChild(createFileResultGroup(filePath, fileResults));
            });
        });
    }
}

function startAutoStatusCheck(scanId) {
    stopAutoStatusCheck();

    if (typeof EventSource !== 'undefined') {
        statusEventSource = new EventSource(`/scanner/status/${encodeURIComponent(scanId)}/stream`);

        statusEventSource.addEventListener('status', function (event) {
            try {
                const data = JSON.parse(event.data);
                handleScanStatusUpdate(scanId, data);
            } catch (e) {
                console.warn('Failed to parse SSE status payload:', e);
            }
        });

        statusEventSource.addEventListener('timeout', function () {
            stopAutoStatusCheck();
            startPollingFallback(scanId);
        });

        statusEventSource.onerror = function () {
            stopAutoStatusCheck();
            startPollingFallback(scanId);
        };

        return;
    }

    startPollingFallback(scanId);
}

function startPollingFallback(scanId) {
    if (statusCheckInterval) {
        clearInterval(statusCheckInterval);
    }

    statusCheckInterval = setInterval(() => {
        checkScanStatus(scanId, true);
    }, 2000);

    checkScanStatus(scanId, true);
}

function stopAutoStatusCheck() {
    if (statusEventSource) {
        statusEventSource.close();
        statusEventSource = null;
    }
    if (statusCheckInterval) {
        clearInterval(statusCheckInterval);
        statusCheckInterval = null;
    }
}

function handleScanStatusUpdate(scanId, data) {
    const contentDiv = document.getElementById('results-content');
    const statusContentDiv = document.getElementById('scan-status-content');

    if (data.status === 'completed' && data.results) {
        stopAutoStatusCheck();
        contentDiv.innerHTML = `<h4>${t('scan.completed', 'Scan completed')}</h4>`;
        displayResults({ scan_id: data.scan_id || scanId, results: data.results });
    } else if (data.status === 'failed') {
        stopAutoStatusCheck();
        setViewState(ViewState.RESULTS);
        contentDiv.innerHTML = `
            <div class="alert alert-danger">
                <h4>${t('scan.failed', 'Scan failed')}</h4>
                <p>${data.error || t('error.scan_occurred', 'An error occurred during scanning')}</p>
            </div>
        `;
    } else {
        setViewState(ViewState.STATUS_CHECK);
        statusContentDiv.innerHTML = `
            <div class="alert alert-info">
                <h4>${t('scan.status', 'Scan status')}: ${data.status}</h4>
                <p><strong>${t('scan.id', 'Scan ID')}:</strong> ${data.scan_id}</p>
                <p>${t('scan.still_processing', 'Scan is still')} ${data.status}. ${t('scan.checking_auto', 'Checking automatically...')}</p>
                <button onclick="checkScanStatus('${scanId}')">${t('scan.refresh_status', 'Refresh Status')}</button>
            </div>
        `;
    }
}

function checkScanStatus(scanId, isAutoCheck = false) {
    fetch(`/scanner/status/${scanId}`)
        .then(response => response.json())
        .then(data => {
            handleScanStatusUpdate(scanId, data);
        })
        .catch(error => {
            if (!isAutoCheck) {
                console.error(t('error.checking_status', 'Error checking scan status:'), error);
                alert(t('error.checking_status', 'Error checking scan status: ') + error.message);
            } else {
                console.warn(t('error.auto_check_failed', 'Auto-check failed:'), error);
            }
        });
}

function groupResultsByFile(results) {
    const grouped = {};
    results.forEach(result => {
        const filePath = result.display_file_path || result.file_path;
        if (!grouped[filePath]) {
            grouped[filePath] = [];
        }
        grouped[filePath].push(result);
    });
    return grouped;
}

function createFileResultGroup(filePath, results) {
    const groupDiv = document.createElement('div');
    groupDiv.className = 'file-result-group';

    const hasInfection = results.some(r => r.is_infected);

    const headerDiv = document.createElement('div');
    headerDiv.className = `file-result-header ${hasInfection ? 'infected' : 'clean'}`;

    let statusText = hasInfection ? t('status.infected', 'INFECTED') : t('status.clean', 'CLEAN');

    headerDiv.innerHTML = `
        <div class="file-header-content">
            <h4>${filePath}</h4>
            <p>${t('status.label', 'Status')}: <strong>${statusText}</strong></p>
        </div>
    `;

    const scannersDiv = document.createElement('div');
    scannersDiv.className = 'scanner-results';

    results.forEach(result => {
        scannersDiv.appendChild(createScannerResultItem(result));
    });

    groupDiv.appendChild(headerDiv);
    groupDiv.appendChild(scannersDiv);

    return groupDiv;
}

function createScannerResultItem(result) {
    const div = document.createElement('div');
    div.className = `scanner-result-item ${result.is_infected ? 'infected' : ''}`;

    let threatsHtml = '';
    if (result.threats && result.threats.length > 0) {
        threatsHtml = `<div class="threats-detail"><strong>${t('threats.detected', 'Detected threats')}:</strong><ul>`;
        result.threats.forEach(threat => {
            if (typeof threat === 'string') {
                threatsHtml += `<li>${threat}</li>`;
            } else {
                threatsHtml += `<li>${String(threat)}</li>`;
            }
        });
        threatsHtml += '</ul></div>';
    }

    let metadataHtml = '';
    if (result.metadata && result.metadata.error) {
        metadataHtml = `<p class="error-message"><strong>${t('error.title', 'Error')}:</strong> ${result.metadata.error}</p>`;
    }

    const statusBadge = result.is_infected ? t('status.infected', 'INFECTED') : t('status.clean', 'CLEAN');

    div.innerHTML = `
        <div class="scanner-header">
            <strong>${result.scanner_name}</strong>
            <span class="status-badge ${result.is_infected ? 'badge-danger' : 'badge-success'}">
                ${statusBadge}
            </span>
            <span class="execution-time">${result.execution_time.toFixed(3)}s</span>
        </div>
        ${threatsHtml}
        ${metadataHtml}
    `;

    return div;
}

document.addEventListener('DOMContentLoaded', function () {
    const languageToggle = document.getElementById('language-toggle');
    const languageSwitcher = languageToggle?.closest('.language-switcher');
    const languageDropdown = document.getElementById('language-dropdown');

    if (languageToggle && languageSwitcher && languageDropdown) {
        languageToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            languageSwitcher.classList.toggle('active');
        });

        document.addEventListener('click', function (e) {
            if (!languageSwitcher.contains(e.target)) {
                languageSwitcher.classList.remove('active');
            }
        });

        languageDropdown.addEventListener('click', function (e) {
            e.stopPropagation();
        });
    }
});
