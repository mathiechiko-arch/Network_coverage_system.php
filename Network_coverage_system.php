<?php
// ============================================
// NEWCASTLE GROUP OF SCHOOLS
// WIRELESS NETWORK COVERAGE MAPPING & OPTIMIZATION SYSTEM
// Single File Application - Just place in htdocs and run
// ============================================
session_start();

// ==================== DATABASE AUTO-SETUP ====================
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'coverage_mapper';

// Create connection without database first
$conn = new mysqli($db_host, $db_user, $db_pass);

// Create database if not exists
$conn->query("CREATE DATABASE IF NOT EXISTS $db_name");
$conn->select_db($db_name);

// Create tables if not exists
$conn->query("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin','technician') DEFAULT 'technician',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS access_points (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ap_name VARCHAR(100) NOT NULL,
    ssid VARCHAR(100) NOT NULL,
    location_description VARCHAR(255),
    latitude DECIMAL(10,8) NOT NULL,
    longitude DECIMAL(11,8) NOT NULL,
    status ENUM('active','inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS signal_readings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    latitude DECIMAL(10,8) NOT NULL,
    longitude DECIMAL(11,8) NOT NULL,
    signal_strength INT NOT NULL,
    network_ssid VARCHAR(100),
    device_type VARCHAR(50),
    location_name VARCHAR(255),
    recorded_by VARCHAR(100),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS coverage_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_name VARCHAR(200) NOT NULL,
    total_points INT DEFAULT 0,
    excellent INT DEFAULT 0,
    good INT DEFAULT 0,
    fair INT DEFAULT 0,
    poor INT DEFAULT 0,
    dead_zones INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS optimization_recommendations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recommendation_type ENUM('new_ap','relocate','remove') NOT NULL,
    recommended_latitude DECIMAL(10,8) NOT NULL,
    recommended_longitude DECIMAL(11,8) NOT NULL,
    priority ENUM('high','medium','low') DEFAULT 'medium',
    reason TEXT,
    status ENUM('pending','implemented','dismissed') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Insert default admin user if not exists (password: admin123)
$check = $conn->query("SELECT id FROM users WHERE username='admin'");
if ($check->num_rows == 0) {
    $pass = password_hash('admin123', PASSWORD_DEFAULT);
    $conn->query("INSERT INTO users (username, password, full_name, role) VALUES ('admin','$pass','System Administrator','admin')");
}

// Insert sample data if empty
$check = $conn->query("SELECT id FROM access_points LIMIT 1");
if ($check->num_rows == 0) {
    $conn->query("INSERT INTO access_points (ap_name, ssid, location_description, latitude, longitude) VALUES
    ('AP-Admin-01','Newcastle_Admin','Administration Block',-17.829222,31.052222),
    ('AP-Library-01','Newcastle_Library','School Library',-17.829500,31.052600),
    ('AP-ClassA-01','Newcastle_ClassA','Classroom Block A',-17.829800,31.053000),
    ('AP-Hall-01','Newcastle_Hall','School Hall',-17.829100,31.053300),
    ('AP-Staff-01','Newcastle_Staff','Staff Room',-17.829400,31.053500)");
}

$check = $conn->query("SELECT id FROM signal_readings LIMIT 1");
if ($check->num_rows == 0) {
    $conn->query("INSERT INTO signal_readings (latitude, longitude, signal_strength, network_ssid, location_name, recorded_by) VALUES
    (-17.829222,31.052222,-42,'Newcastle_Admin','Admin Reception','System'),
    (-17.829240,31.052240,-55,'Newcastle_Admin','Admin Corridor','System'),
    (-17.829260,31.052260,-68,'Newcastle_Admin','Admin Back Office','System'),
    (-17.829500,31.052600,-38,'Newcastle_Library','Library Entrance','System'),
    (-17.829520,31.052620,-47,'Newcastle_Library','Reading Area','System'),
    (-17.829550,31.052650,-72,'Newcastle_Library','Library Corner','System'),
    (-17.829580,31.052680,-84,'Newcastle_Library','Behind Stacks','System'),
    (-17.829800,31.053000,-44,'Newcastle_ClassA','Classroom A1 Front','System'),
    (-17.829830,31.053030,-58,'Newcastle_ClassA','Classroom A1 Middle','System'),
    (-17.829860,31.053060,-76,'Newcastle_ClassA','Classroom A1 Back','System'),
    (-17.829890,31.053090,-88,'Newcastle_ClassA','Behind Block A','System'),
    (-17.829100,31.053300,-36,'Newcastle_Hall','Hall Stage','System'),
    (-17.829140,31.053340,-52,'Newcastle_Hall','Hall Seating','System'),
    (-17.829200,31.053400,-79,'Newcastle_Hall','Hall Back Wall','System'),
    (-17.829400,31.053500,-41,'Newcastle_Staff','Staff Room Main','System'),
    (-17.829440,31.053540,-63,'Newcastle_Staff','Staff Kitchen','System'),
    (-17.829600,31.052800,-81,'Newcastle_Admin','Between Buildings','System'),
    (-17.829700,31.052900,-86,'Newcastle_ClassA','Parking Area','System')");
}

// ==================== HANDLE AJAX REQUESTS ====================
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    $action = $_GET['action'];

    if ($action == 'get_readings') {
        $result = $conn->query("SELECT * FROM signal_readings ORDER BY created_at DESC");
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data);
        exit;
    }

    if ($action == 'add_reading') {
        $input = json_decode(file_get_contents('php://input'), true);
        $lat = floatval($input['latitude']);
        $lng = floatval($input['longitude']);
        $signal = intval($input['signal_strength']);
        $ssid = $conn->real_escape_string($input['network_ssid']);
        $location = $conn->real_escape_string($input['location_name']);
        $by = $conn->real_escape_string($input['recorded_by'] ?? 'Anonymous');
        
        $conn->query("INSERT INTO signal_readings (latitude, longitude, signal_strength, network_ssid, location_name, recorded_by) 
                      VALUES ($lat, $lng, $signal, '$ssid', '$location', '$by')");
        echo json_encode(['success' => true, 'id' => $conn->insert_id]);
        exit;
    }

    if ($action == 'delete_reading') {
        $id = intval($_GET['id']);
        $conn->query("DELETE FROM signal_readings WHERE id=$id");
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action == 'get_aps') {
        $result = $conn->query("SELECT * FROM access_points WHERE status='active'");
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data);
        exit;
    }

    if ($action == 'get_recommendations') {
        $result = $conn->query("SELECT * FROM optimization_recommendations ORDER BY priority ASC, created_at DESC");
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        echo json_encode($data);
        exit;
    }

    if ($action == 'get_stats') {
        $total = $conn->query("SELECT COUNT(*) as cnt FROM signal_readings")->fetch_assoc()['cnt'];
        $excellent = $conn->query("SELECT COUNT(*) as cnt FROM signal_readings WHERE signal_strength > -50")->fetch_assoc()['cnt'];
        $good = $conn->query("SELECT COUNT(*) as cnt FROM signal_readings WHERE signal_strength BETWEEN -65 AND -50")->fetch_assoc()['cnt'];
        $fair = $conn->query("SELECT COUNT(*) as cnt FROM signal_readings WHERE signal_strength BETWEEN -75 AND -65")->fetch_assoc()['cnt'];
        $poor = $conn->query("SELECT COUNT(*) as cnt FROM signal_readings WHERE signal_strength BETWEEN -85 AND -75")->fetch_assoc()['cnt'];
        $dead = $conn->query("SELECT COUNT(*) as cnt FROM signal_readings WHERE signal_strength < -85")->fetch_assoc()['cnt'];
        $avg = $conn->query("SELECT AVG(signal_strength) as avg FROM signal_readings")->fetch_assoc()['avg'];
        
        echo json_encode([
            'total' => $total,
            'excellent' => $excellent,
            'good' => $good,
            'fair' => $fair,
            'poor' => $poor,
            'dead' => $dead,
            'average' => round($avg, 1)
        ]);
        exit;
    }

    if ($action == 'generate_recommendations') {
        // Clear old pending recommendations
        $conn->query("DELETE FROM optimization_recommendations WHERE status='pending'");
        
        // Find dead zones (signal < -85) and generate recommendations
        $deadZones = $conn->query("SELECT latitude, longitude, signal_strength, location_name 
                                    FROM signal_readings WHERE signal_strength < -85");
        $added = 0;
        while ($zone = $deadZones->fetch_assoc()) {
            $lat = $zone['latitude'] + (rand(-5,5)/10000);
            $lng = $zone['longitude'] + (rand(-5,5)/10000);
            $reason = "Dead zone detected at ".$zone['location_name']." (".$zone['signal_strength']." dBm). New AP needed.";
            $conn->query("INSERT INTO optimization_recommendations 
                         (recommendation_type, recommended_latitude, recommended_longitude, priority, reason) 
                         VALUES ('new_ap', $lat, $lng, 'high', '$reason')");
            $added++;
        }
        
        // Find weak areas
        $weakAreas = $conn->query("SELECT latitude, longitude, signal_strength, location_name 
                                    FROM signal_readings WHERE signal_strength BETWEEN -85 AND -75 LIMIT 3");
        while ($area = $weakAreas->fetch_assoc()) {
            $lat = $area['latitude'] + (rand(-3,3)/10000);
            $lng = $area['longitude'] + (rand(-3,3)/10000);
            $reason = "Weak signal at ".$area['location_name']." (".$area['signal_strength']." dBm). Relocate nearby AP.";
            $conn->query("INSERT INTO optimization_recommendations 
                         (recommendation_type, recommended_latitude, recommended_longitude, priority, reason) 
                         VALUES ('relocate', $lat, $lng, 'medium', '$reason')");
            $added++;
        }
        
        echo json_encode(['success' => true, 'recommendations_generated' => $added]);
        exit;
    }

    if ($action == 'clear_readings') {
        $conn->query("TRUNCATE TABLE signal_readings");
        echo json_encode(['success' => true]);
        exit;
    }
}

// ==================== PAGE RENDERING ====================
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Newcastle Group of Schools - Wireless Coverage Mapper</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary: #1a73e8;
            --success: #0d904f;
            --warning: #e37400;
            --danger: #d93025;
            --dark: #1e3a5f;
            --light: #f8f9fa;
            --excellent: #0d904f;
            --good: #34a853;
            --fair: #fbbc04;
            --poor: #e37400;
            --dead: #d93025;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #f0f2f5;
            height: 100vh;
            overflow: hidden;
        }
        /* Header */
        .app-header {
            background: linear-gradient(135deg, #1e3a5f 0%, #2c5282 100%);
            color: white;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
            z-index: 1000;
            position: relative;
        }
        .app-header .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.3rem;
            font-weight: 700;
        }
        .app-header .logo i { font-size: 2rem; color: #fbbc04; }
        .header-actions { display: flex; gap: 10px; align-items: center; }
        .badge-school {
            background: rgba(255,255,255,0.2);
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.85rem;
        }
        /* Layout */
        .main-container {
            display: flex;
            height: calc(100vh - 60px);
        }
        /* Sidebar */
        .sidebar {
            width: 380px;
            background: white;
            border-right: 1px solid #e0e0e0;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
        }
        .sidebar-section {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }
        .sidebar-section h5 {
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #666;
            margin-bottom: 12px;
            font-weight: 600;
        }
        /* Stats Cards */
        .stats-row {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 8px;
        }
        .stat-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 12px 8px;
            text-align: center;
            border: 2px solid transparent;
            transition: all 0.2s;
        }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .stat-card .stat-value { font-size: 1.5rem; font-weight: 700; }
        .stat-card .stat-label { font-size: 0.7rem; color: #777; margin-top: 2px; }
        .stat-card.excellent { border-color: var(--excellent); }
        .stat-card.good { border-color: var(--good); }
        .stat-card.fair { border-color: var(--fair); }
        .stat-card.poor { border-color: var(--poor); }
        .stat-card.dead { border-color: var(--dead); }
        .stat-card.excellent .stat-value { color: var(--excellent); }
        .stat-card.good .stat-value { color: var(--good); }
        .stat-card.fair .stat-value { color: var(--fair); }
        .stat-card.poor .stat-value { color: var(--poor); }
        .stat-card.dead .stat-value { color: var(--dead); }
        /* Buttons */
        .btn-action {
            width: 100%;
            padding: 10px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.2s;
            margin-bottom: 8px;
        }
        .btn-action:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
        .btn-primary-action { background: var(--primary); color: white; }
        .btn-success-action { background: var(--success); color: white; }
        .btn-warning-action { background: var(--warning); color: white; }
        .btn-danger-action { background: var(--danger); color: white; }
        /* Signal Meter */
        .signal-meter {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 15px;
            text-align: center;
        }
        .signal-display {
            font-size: 3rem;
            font-weight: 800;
            transition: color 0.3s;
        }
        .signal-bars {
            display: flex;
            justify-content: center;
            gap: 4px;
            align-items: flex-end;
            height: 40px;
            margin: 10px 0;
        }
        .signal-bar {
            width: 14px;
            border-radius: 3px;
            transition: all 0.3s;
        }
        .signal-bar:nth-child(1) { height: 20%; }
        .signal-bar:nth-child(2) { height: 40%; }
        .signal-bar:nth-child(3) { height: 60%; }
        .signal-bar:nth-child(4) { height: 80%; }
        .signal-bar:nth-child(5) { height: 100%; }
        .signal-bar.active { background: var(--success); }
        .signal-bar.inactive { background: #ddd; }
        /* Map Area */
        .map-area {
            flex: 1;
            position: relative;
        }
        #map {
            width: 100%;
            height: 100%;
        }
        /* Legend */
        .map-legend {
            position: absolute;
            bottom: 30px;
            right: 15px;
            background: white;
            padding: 12px 16px;
            border-radius: 10px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.15);
            z-index: 999;
            font-size: 0.8rem;
        }
        .legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 4px 0;
        }
        .legend-dot {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 2px solid rgba(0,0,0,0.3);
        }
        /* Reading List */
        .reading-list {
            max-height: 250px;
            overflow-y: auto;
        }
        .reading-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 10px;
            border-bottom: 1px solid #f0f0f0;
            font-size: 0.85rem;
            transition: background 0.2s;
        }
        .reading-item:hover { background: #f8f9fa; }
        .reading-signal {
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 0.8rem;
        }
        .signal-excellent { background: #d4edda; color: #155724; }
        .signal-good { background: #cce5ff; color: #004085; }
        .signal-fair { background: #fff3cd; color: #856404; }
        .signal-poor { background: #ffe5cc; color: #7a3d00; }
        .signal-dead { background: #f8d7da; color: #721c24; }
        /* Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.active { display: flex; }
        .modal-box {
            background: white;
            border-radius: 16px;
            padding: 25px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
        }
        .modal-box h4 { margin-bottom: 20px; color: var(--dark); }
        /* Responsive */
        @media (max-width: 768px) {
            .main-container { flex-direction: column; }
            .sidebar { width: 100%; max-height: 45vh; }
            .map-area { height: 55vh; }
            .stats-row { grid-template-columns: 1fr 1fr 1fr; }
        }
    </style>
</head>
<body>

<!-- HEADER -->
<header class="app-header">
    <div class="logo">
        <i class="bi bi-wifi"></i>
        <span>Coverage Mapper</span>
    </div>
    <div class="header-actions">
        <span class="badge-school">
            <i class="bi bi-building"></i> Newcastle Group of Schools
        </span>
        <span class="badge-school" id="clockDisplay">--:--</span>
    </div>
</header>

<!-- MAIN CONTAINER -->
<div class="main-container">
    
    <!-- SIDEBAR -->
    <aside class="sidebar">
        
        <!-- Stats Section -->
        <div class="sidebar-section">
            <h5><i class="bi bi-bar-chart-fill"></i> Coverage Statistics</h5>
            <div class="stats-row" id="statsContainer">
                <div class="stat-card excellent">
                    <div class="stat-value" id="statExcellent">0</div>
                    <div class="stat-label">Excellent (>-50)</div>
                </div>
                <div class="stat-card good">
                    <div class="stat-value" id="statGood">0</div>
                    <div class="stat-label">Good (-50~-65)</div>
                </div>
                <div class="stat-card fair">
                    <div class="stat-value" id="statFair">0</div>
                    <div class="stat-label">Fair (-65~-75)</div>
                </div>
                <div class="stat-card poor">
                    <div class="stat-value" id="statPoor">0</div>
                    <div class="stat-label">Poor (-75~-85)</div>
                </div>
                <div class="stat-card dead">
                    <div class="stat-value" id="statDead">0</div>
                    <div class="stat-label">Dead (<-85)</div>
                </div>
            </div>
            <div style="text-align:center;margin-top:8px;font-size:0.85rem;color:#666;">
                Total Readings: <strong id="statTotal">0</strong> | 
                Average: <strong id="statAvg">0</strong> dBm
            </div>
        </div>
        
        <!-- Signal Meter -->
        <div class="sidebar-section">
            <h5><i class="bi bi-reception-4"></i> Live Signal Meter</h5>
            <div class="signal-meter">
                <div class="signal-display" id="signalValue">-- dBm</div>
                <div class="signal-bars" id="signalBars">
                    <div class="signal-bar inactive"></div>
                    <div class="signal-bar inactive"></div>
                    <div class="signal-bar inactive"></div>
                    <div class="signal-bar inactive"></div>
                    <div class="signal-bar inactive"></div>
                </div>
                <small id="signalLocation" style="color:#888;">Click map to check signal</small>
            </div>
        </div>
        
        <!-- Actions -->
        <div class="sidebar-section">
            <h5><i class="bi bi-tools"></i> Actions</h5>
            <button class="btn-action btn-primary-action" onclick="toggleAddMode()">
                <i class="bi bi-plus-circle"></i> Add Signal Reading
            </button>
            <button class="btn-action btn-success-action" onclick="generateRecommendations()">
                <i class="bi bi-lightbulb"></i> Generate Optimization Plan
            </button>
            <button class="btn-action btn-warning-action" onclick="refreshData()">
                <i class="bi bi-arrow-clockwise"></i> Refresh All Data
            </button>
            <button class="btn-action btn-danger-action" onclick="clearAllReadings()">
                <i class="bi bi-trash"></i> Clear All Readings
            </button>
            <div id="addModeIndicator" style="display:none;background:#fff3cd;padding:8px;border-radius:8px;margin-top:8px;text-align:center;font-weight:600;color:#856404;">
                🎯 Click anywhere on map to add reading
            </div>
        </div>
        
        <!-- Recent Readings -->
        <div class="sidebar-section">
            <h5><i class="bi bi-list-ul"></i> Recent Readings</h5>
            <div class="reading-list" id="readingList">
                <div style="text-align:center;color:#aaa;padding:20px;">Loading...</div>
            </div>
        </div>
        
        <!-- Recommendations -->
        <div class="sidebar-section" id="recommendationsSection" style="display:none;">
            <h5><i class="bi bi-lightbulb-fill text-warning"></i> Recommendations</h5>
            <div id="recommendationsList"></div>
        </div>
        
    </aside>
    
    <!-- MAP AREA -->
    <div class="map-area">
        <div id="map"></div>
        <div class="map-legend">
            <strong style="font-size:0.85rem;">Signal Strength</strong>
            <div class="legend-item"><div class="legend-dot" style="background:#0d904f;"></div> Excellent (>-50 dBm)</div>
            <div class="legend-item"><div class="legend-dot" style="background:#34a853;"></div> Good (-50 to -65)</div>
            <div class="legend-item"><div class="legend-dot" style="background:#fbbc04;"></div> Fair (-65 to -75)</div>
            <div class="legend-item"><div class="legend-dot" style="background:#e37400;"></div> Poor (-75 to -85)</div>
            <div class="legend-item"><div class="legend-dot" style="background:#d93025;"></div> Dead Zone (<-85)</div>
            <div class="legend-item"><div style="width:14px;height:14px;background:#1a73e8;border-radius:50%;border:2px solid white;"></div> Access Point</div>
            <div class="legend-item"><i class="bi bi-star-fill" style="color:#ff6b00;"></i> Recommended AP</div>
        </div>
    </div>
</div>

<!-- ADD READING MODAL -->
<div class="modal-overlay" id="addModal">
    <div class="modal-box">
        <h4><i class="bi bi-plus-circle"></i> Add Signal Reading</h4>
        <div class="mb-3">
            <label class="form-label">Latitude</label>
            <input type="text" class="form-control" id="modalLat" readonly>
        </div>
        <div class="mb-3">
            <label class="form-label">Longitude</label>
            <input type="text" class="form-control" id="modalLng" readonly>
        </div>
        <div class="mb-3">
            <label class="form-label">Signal Strength (dBm)</label>
            <input type="range" class="form-range" id="modalSignal" min="-100" max="-30" value="-65" oninput="document.getElementById('modalSignalVal').textContent=this.value+' dBm'">
            <div style="text-align:center;font-weight:700;font-size:1.2rem;" id="modalSignalVal">-65 dBm</div>
        </div>
        <div class="mb-3">
            <label class="form-label">Network SSID</label>
            <input type="text" class="form-control" id="modalSSID" value="Newcastle_WiFi" placeholder="WiFi network name">
        </div>
        <div class="mb-3">
            <label class="form-label">Location Name</label>
            <input type="text" class="form-control" id="modalLocation" placeholder="e.g., Admin Office, Classroom A1">
        </div>
        <div class="mb-3">
            <label class="form-label">Recorded By</label>
            <input type="text" class="form-control" id="modalRecordedBy" value="Site Survey" placeholder="Your name">
        </div>
        <div style="display:flex;gap:10px;">
            <button class="btn btn-success flex-grow-1" onclick="saveReading()">
                <i class="bi bi-check-circle"></i> Save Reading
            </button>
            <button class="btn btn-secondary" onclick="closeModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- SCRIPTS -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ==================== GLOBAL VARIABLES ====================
let map;
let signalMarkers = [];
let apMarkers = [];
let recommendationMarkers = [];
let addMode = false;
let pendingLat = null;
let pendingLng = null;

// Newcastle Group of Schools coordinates (Harare area)
const SCHOOL_CENTER = [-17.8294, 31.0528];
const DEFAULT_ZOOM = 17;

// ==================== INITIALIZE MAP ====================
function initMap() {
    map = L.map('map').setView(SCHOOL_CENTER, DEFAULT_ZOOM);
    
    // OpenStreetMap tiles
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors | Newcastle Group of Schools',
        maxZoom: 20
    }).addTo(map);
    
    // School boundary (approximate)
    const schoolBoundary = [
        [-17.8290, 31.0520],
        [-17.8290, 31.0538],
        [-17.8300, 31.0538],
        [-17.8300, 31.0520]
    ];
    L.polygon(schoolBoundary, {
        color: '#1e3a5f',
        weight: 3,
        fillColor: '#1e3a5f',
        fillOpacity: 0.05,
        dashArray: '10, 5'
    }).addTo(map).bindPopup('<strong>Newcastle Group of Schools</strong><br>Campus Boundary');
    
    // School label
    L.marker(SCHOOL_CENTER, {
        icon: L.divIcon({
            className: 'school-label',
            html: '<div style="background:#1e3a5f;color:white;padding:5px 12px;border-radius:20px;font-weight:700;font-size:14px;white-space:nowrap;box-shadow:0 2px 8px rgba(0,0,0,0.3);">🏫 Newcastle Group of Schools</div>',
            iconSize: [200, 30],
            iconAnchor: [100, 15]
        })
    }).addTo(map);
    
    // Click handler for adding readings
    map.on('click', function(e) {
        if (addMode) {
            pendingLat = e.latlng.lat;
            pendingLng = e.latlng.lng;
            document.getElementById('modalLat').value = pendingLat.toFixed(8);
            document.getElementById('modalLng').value = pendingLng.toFixed(8);
            document.getElementById('addModal').classList.add('active');
        }
    });
    
    // Load data
    loadAllData();
}

// ==================== LOAD ALL DATA ====================
function loadAllData() {
    loadReadings();
    loadAccessPoints();
    loadRecommendations();
    loadStats();
}

// ==================== LOAD SIGNAL READINGS ====================
function loadReadings() {
    fetch('?action=get_readings')
        .then(res => res.json())
        .then(data => {
            // Clear existing markers
            signalMarkers.forEach(m => map.removeLayer(m));
            signalMarkers = [];
            
            // Update reading list
            const listEl = document.getElementById('readingList');
            if (data.length === 0) {
                listEl.innerHTML = '<div style="text-align:center;color:#aaa;padding:20px;">No readings yet. Add some!</div>';
            } else {
                listEl.innerHTML = data.slice(0, 15).map(r => {
                    let signalClass = 'signal-dead';
                    if (r.signal_strength > -50) signalClass = 'signal-excellent';
                    else if (r.signal_strength > -65) signalClass = 'signal-good';
                    else if (r.signal_strength > -75) signalClass = 'signal-fair';
                    else if (r.signal_strength > -85) signalClass = 'signal-poor';
                    
                    return `
                        <div class="reading-item">
                            <div>
                                <strong>${r.location_name || 'Unknown'}</strong><br>
                                <small style="color:#888;">${r.latitude.toFixed(5)}, ${r.longitude.toFixed(5)}</small>
                            </div>
                            <div>
                                <span class="reading-signal ${signalClass}">${r.signal_strength} dBm</span>
                                <button class="btn btn-sm text-danger" onclick="deleteReading(${r.id})" title="Delete"><i class="bi bi-x-circle"></i></button>
                            </div>
                        </div>
                    `;
                }).join('');
            }
            
            // Add markers to map
            data.forEach(r => {
                const color = getSignalColor(r.signal_strength);
                const size = getSignalSize(r.signal_strength);
                
                const marker = L.circleMarker([r.latitude, r.longitude], {
                    radius: size,
                    fillColor: color,
                    color: '#fff',
                    weight: 1.5,
                    fillOpacity: 0.8
                }).addTo(map);
                
                marker.bindPopup(`
                    <strong>${r.location_name || 'Unknown Location'}</strong><br>
                    Signal: <b style="color:${color}">${r.signal_strength} dBm</b><br>
                    Network: ${r.network_ssid || 'N/A'}<br>
                    <small>${new Date(r.created_at).toLocaleString()}</small>
                `);
                
                signalMarkers.push(marker);
            });
        });
}

// ==================== LOAD ACCESS POINTS ====================
function loadAccessPoints() {
    fetch('?action=get_aps')
        .then(res => res.json())
        .then(data => {
            apMarkers.forEach(m => map.removeLayer(m));
            apMarkers = [];
            
            data.forEach(ap => {
                const marker = L.marker([ap.latitude, ap.longitude], {
                    icon: L.divIcon({
                        className: 'ap-marker',
                        html: '<div style="background:#1a73e8;color:white;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:3px solid white;box-shadow:0 2px 8px rgba(0,0,0,0.3);font-size:14px;">📡</div>',
                        iconSize: [28, 28],
                        iconAnchor: [14, 14]
                    })
                }).addTo(map);
                
                marker.bindPopup(`
                    <strong>${ap.ap_name}</strong><br>
                    SSID: ${ap.ssid}<br>
                    Location: ${ap.location_description}<br>
                    Status: <span style="color:#0d904f;">● Active</span>
                `);
                
                // Coverage radius circle
                L.circle([ap.latitude, ap.longitude], {
                    radius: 50,
                    color: '#1a73e8',
                    fillColor: '#1a73e8',
                    fillOpacity: 0.08,
                    weight: 1,
                    dashArray: '5, 5'
                }).addTo(map);
                
                apMarkers.push(marker);
            });
        });
}

// ==================== LOAD RECOMMENDATIONS ====================
function loadRecommendations() {
    fetch('?action=get_recommendations')
        .then(res => res.json())
        .then(data => {
            recommendationMarkers.forEach(m => map.removeLayer(m));
            recommendationMarkers = [];
            
            if (data.length > 0) {
                document.getElementById('recommendationsSection').style.display = 'block';
                document.getElementById('recommendationsList').innerHTML = data.map(rec => `
                    <div style="background:#fff8e1;padding:10px;border-radius:8px;margin-bottom:8px;border-left:4px solid ${rec.priority === 'high' ? '#d93025' : rec.priority === 'medium' ? '#e37400' : '#fbbc04'};">
                        <strong>${rec.recommendation_type === 'new_ap' ? '🆕 New AP' : '🔄 Relocate AP'}</strong>
                        <span style="float:right;font-size:0.7rem;background:${rec.priority === 'high' ? '#d93025' : rec.priority === 'medium' ? '#e37400' : '#fbbc04'};color:white;padding:2px 8px;border-radius:10px;">${rec.priority}</span>
                        <br><small>${rec.reason}</small>
                    </div>
                `).join('');
                
                data.forEach(rec => {
                    const icon = rec.recommendation_type === 'new_ap' ? '⭐' : '🔄';
                    const marker = L.marker([rec.recommended_latitude, rec.recommended_longitude], {
                        icon: L.divIcon({
                            className: 'rec-marker',
                            html: `<div style="background:#ff6b00;color:white;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:3px solid white;box-shadow:0 2px 8px rgba(255,107,0,0.5);font-size:16px;">${icon}</div>`,
                            iconSize: [30, 30],
                            iconAnchor: [15, 15]
                        })
                    }).addTo(map);
                    marker.bindPopup(`<strong>Recommendation</strong><br>${rec.reason}<br><small>Priority: ${rec.priority}</small>`);
                    recommendationMarkers.push(marker);
                });
            } else {
                document.getElementById('recommendationsSection').style.display = 'none';
            }
        });
}

// ==================== LOAD STATISTICS ====================
function loadStats() {
    fetch('?action=get_stats')
        .then(res => res.json())
        .then(data => {
            document.getElementById('statTotal').textContent = data.total;
            document.getElementById('statAvg').textContent = data.average;
            document.getElementById('statExcellent').textContent = data.excellent;
            document.getElementById('statGood').textContent = data.good;
            document.getElementById('statFair').textContent = data.fair;
            document.getElementById('statPoor').textContent = data.poor;
            document.getElementById('statDead').textContent = data.dead;
        });
}

// ==================== GET SIGNAL COLOR ====================
function getSignalColor(dbm) {
    if (dbm > -50) return '#0d904f';      // Excellent - Green
    if (dbm > -65) return '#34a853';      // Good - Light Green
    if (dbm > -75) return '#fbbc04';      // Fair - Yellow
    if (dbm > -85) return '#e37400';      // Poor - Orange
    return '#d93025';                      // Dead - Red
}

// ==================== GET SIGNAL SIZE ====================
function getSignalSize(dbm) {
    if (dbm > -50) return 12;
    if (dbm > -65) return 10;
    if (dbm > -75) return 8;
    if (dbm > -85) return 6;
    return 5;
}

// ==================== UPDATE SIGNAL METER ====================
function updateSignalMeter(dbm) {
    const display = document.getElementById('signalValue');
    const bars = document.getElementById('signalBars').children;
    
    if (dbm === null || dbm === undefined) {
        display.textContent = '-- dBm';
        display.style.color = '#666';
        Array.from(bars).forEach(b => { b.classList.remove('active'); b.classList.add('inactive'); });
        return;
    }
    
    display.textContent = dbm + ' dBm';
    
    let activeBars = 0;
    if (dbm > -50) { activeBars = 5; display.style.color = '#0d904f'; }
    else if (dbm > -65) { activeBars = 4; display.style.color = '#34a853'; }
    else if (dbm > -75) { activeBars = 3; display.style.color = '#fbbc04'; }
    else if (dbm > -85) { activeBars = 2; display.style.color = '#e37400'; }
    else { activeBars = 1; display.style.color = '#d93025'; }
    
    Array.from(bars).forEach((bar, i) => {
        if (i < activeBars) {
            bar.classList.add('active');
            bar.classList.remove('inactive');
        } else {
            bar.classList.remove('active');
            bar.classList.add('inactive');
        }
    });
}

// ==================== TOGGLE ADD MODE ====================
function toggleAddMode() {
    addMode = !addMode;
    const indicator = document.getElementById('addModeIndicator');
    if (addMode) {
        indicator.style.display = 'block';
        map.getContainer().style.cursor = 'crosshair';
        // Flash effect
        let flashes = 0;
        const flashInterval = setInterval(() => {
            indicator.style.opacity = indicator.style.opacity === '0.5' ? '1' : '0.5';
            flashes++;
            if (flashes > 6) { clearInterval(flashInterval); indicator.style.opacity = '1'; }
        }, 300);
    } else {
        indicator.style.display = 'none';
        map.getContainer().style.cursor = '';
    }
}

// ==================== SAVE READING ====================
function saveReading() {
    const data = {
        latitude: parseFloat(document.getElementById('modalLat').value),
        longitude: parseFloat(document.getElementById('modalLng').value),
        signal_strength: parseInt(document.getElementById('modalSignal').value),
        network_ssid: document.getElementById('modalSSID').value,
        location_name: document.getElementById('modalLocation').value,
        recorded_by: document.getElementById('modalRecordedBy').value
    };
    
    fetch('?action=add_reading', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    })
    .then(res => res.json())
    .then(result => {
        if (result.success) {
            closeModal();
            refreshData();
            updateSignalMeter(data.signal_strength);
            document.getElementById('signalLocation').textContent = data.location_name || 'Custom location';
        } else {
            alert('Error saving reading!');
        }
    });
}

// ==================== DELETE READING ====================
function deleteReading(id) {
    if (confirm('Delete this reading?')) {
        fetch('?action=delete_reading&id=' + id)
            .then(() => refreshData());
    }
}

// ==================== GENERATE RECOMMENDATIONS ====================
function generateRecommendations() {
    if (confirm('Analyze current data and generate optimization recommendations?')) {
        fetch('?action=generate_recommendations')
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('Generated ' + data.recommendations_generated + ' recommendations!');
                    loadRecommendations();
                }
            });
    }
}

// ==================== CLEAR ALL READINGS ====================
function clearAllReadings() {
    if (confirm('⚠️ Delete ALL signal readings? This cannot be undone!')) {
        fetch('?action=clear_readings')
            .then(() => refreshData());
    }
}

// ==================== REFRESH ALL DATA ====================
function refreshData() {
    loadAllData();
}

// ==================== CLOSE MODAL ====================
function closeModal() {
    document.getElementById('addModal').classList.remove('active');
}

// ==================== CLOCK ====================
function updateClock() {
    const now = new Date();
    document.getElementById('clockDisplay').textContent = 
        now.toLocaleTimeString('en-ZW', { hour12: true, timeZone: 'Africa/Harare' });
}
setInterval(updateClock, 1000);
updateClock();

// ==================== KEYBOARD SHORTCUTS ====================
document.addEventListener('keydown', function(e) {
    if (e.key === 'a' && e.ctrlKey) {
        e.preventDefault();
        toggleAddMode();
    }
    if (e.key === 'r' && e.ctrlKey) {
        e.preventDefault();
        refreshData();
    }
    if (e.key === 'Escape') {
        closeModal();
        if (addMode) toggleAddMode();
    }
});

// ==================== STARTUP ====================
window.addEventListener('DOMContentLoaded', function() {
    initMap();
});

console.log('📡 Newcastle Group of Schools - Wireless Coverage Mapping System');
console.log('🏫 Ready to map and optimize your school network!');
console.log('💡 Tips:');
console.log('  - Press Ctrl+A to toggle Add Reading mode');
console.log('  - Click on the map in Add mode to place a reading');
console.log('  - Press Ctrl+R to refresh all data');
console.log('  - Press Esc to close modals');
</script>

</body>
</html>
