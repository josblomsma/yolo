<?php
/* Template Name: Boot Tracker - Multi Waypoint */

if( $_GET['yolo']=="yis") {

// --- WordPress Paden ---
$theme_uri = get_stylesheet_directory_uri();
$theme_dir = get_stylesheet_directory();
$site_url = home_url();

// --- PHP ---
$locations = []; $activeTrip = null; $lastStatus = null; $logboek = null;
$routes_dir = $theme_dir . '/routes/';
$statusFile = $theme_dir . '/bootStatus.json';
$logFile = $theme_dir . '/logboek.json';

// Scan jingles
$jingle_urls = [];
$jingles_dir = $theme_dir . '/jingles/';
$jingles_uri = $theme_uri . '/jingles/';
if (is_dir($jingles_dir)) {
	$jingle_files = glob($jingles_dir . '*.mp3');
	if ($jingle_files) {
		foreach ($jingle_files as $file) {
			$jingle_urls[] = $jingles_uri . basename($file);
		}
	}
}

// Scan routes voor locaties
if (is_dir($routes_dir)) {
	$files = glob($routes_dir . '*.json');
	if ($files) {
		foreach ($files as $file) {
			$filename = pathinfo($file, PATHINFO_FILENAME);
			$parts = explode('-', $filename);
			if (count($parts) === 2) {
				$locations[] = $parts[0];
				$locations[] = $parts[1];
			}
		}
	}
}
$locations = array_unique($locations);
sort($locations);

if (file_exists($statusFile)) $lastStatus = json_decode(file_get_contents($statusFile), true);
if (file_exists($logFile)) $logboek = json_decode(file_get_contents($logFile), true);
if($lastStatus && isset($lastStatus['path'])) $activeTrip = ['path' => $lastStatus['path']];

$now = new DateTime('now', new DateTimeZone('Europe/Amsterdam'));
$datetime_local_default = $now->format('Y-m-d\TH:i');

$admin_style = !isset($_GET['admin']) ? 'display: none' : '';
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8">
<title>Radio Getijd - Multi Waypoint</title>
<link href="https://unpkg.com/maplibre-gl@4.1.0/dist/maplibre-gl.css" rel="stylesheet" />
<script src="https://unpkg.com/maplibre-gl@4.1.0/dist/maplibre-gl.js"></script>
<script src='https://npmcdn.com/@turf/turf/turf.min.js'></script>
<meta name="viewport" content="width=device-width, initial-scale=1" />
<link rel="stylesheet" href="<?php echo $theme_uri; ?>/fonts/rottum/rottum.css">

<style>
body { margin: 0; padding: 0; font-family: 'Rottum', sans-serif; }

:root {
	--theRed: #ff3400;
	--theBlue: #d6e4ec;
	--theWhite: #F5EDE1;
}

#map { position: absolute; top: 0; bottom: 0; width: 100%; }

/* === WAYPOINT UI STYLES === */
.ui-panel {
	position: absolute; top: 10px; z-index: 1; background: rgba(245, 237, 225, 1);
	padding: 15px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.2);
}

#controls {
	right: 10px;
	min-width: 280px;
	max-width: 350px;
	max-height: 90vh;
	overflow-y: auto;
	z-index: 99;
}

#waypoints-container {
	margin: 10px 0;
	border: 1px solid #ddd;
	border-radius: 4px;
	padding: 10px;
	background: #fafafa;
}

.waypoint-item {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-bottom: 8px;
	padding: 8px;
	background: white;
	border-radius: 4px;
	border: 1px solid #e0e0e0;
}

.waypoint-number {
	font-weight: bold;
	min-width: 24px;
	color: #555;
}

.waypoint-select {
	flex: 1;
	padding: 6px;
	border: 1px solid #ccc;
	border-radius: 4px;
	font-family: 'Rottum', sans-serif;
}

.waypoint-controls {
	display: flex;
	gap: 4px;
}

.btn-small {
	padding: 4px 8px;
	font-size: 12px;
	cursor: pointer;
	border: 1px solid #ccc;
	background: #f0f0f0;
	border-radius: 3px;
}

.btn-small:hover {
	background: #e0e0e0;
}

.btn-danger {
	background: #ff6b6b;
	color: white;
	border-color: #ff5252;
}

.btn-danger:hover {
	background: #ff5252;
}

#add-waypoint-btn {
	width: 100%;
	padding: 8px;
	margin-top: 8px;
	background: var(--theBlue);
	border: 1px solid #ccc;
	border-radius: 4px;
	cursor: pointer;
	font-family: 'Rottum', sans-serif;
	font-weight: bold;
}

#add-waypoint-btn:hover {
	background: #c5d3db;
}

h3 {
	margin: 0 0 10px 0;
	font-size: 16px;
}

label {
	display: block;
	margin-top: 10px;
	margin-bottom: 5px;
	font-size: 14px;
	font-weight: bold;
}

.checkbox-label {
	display: flex;
	align-items: center;
	font-weight: normal;
}

.checkbox-label input {
	margin-right: 8px;
	width: auto;
}

input[type="datetime-local"], button {
	width: 100%;
	padding: 8px;
	margin-bottom: 10px;
	border: 1px solid #ccc;
	border-radius: 4px;
	box-sizing: border-box;
	font-family: 'Rottum', sans-serif;
}

button {
	background: #F5EDE1;
	color: black;
	cursor: pointer;
	border-color: #007bff;
	font-weight: bold;
}

button:hover {
	background: #e5ddd1;
}

button:disabled {
	opacity: 0.5;
	cursor: not-allowed;
}

#status {
	margin-top: 15px;
	padding-top: 10px;
	border-top: 1px solid #eee;
}

#status div {
	margin: 3px 0;
	font-size: 12px;
}

#sim_status {
	font-weight: bold;
	color: #003388;
}

/* Simplified map styles */
.ship-marker-container { width: 40px; height: 40px; position: relative; z-index: 9; }
.pulsing-circle, .ship-arrow { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); }
.ship-arrow {
	background-image: url('<?php echo $theme_uri; ?>/boat_arrow-white.png');
	background-size: contain;
	background-repeat: no-repeat;
	width: 70px;
	height: 70px;
	z-index: 2;
}
.pulsing-circle {
	position: relative;
	width: 20px;
	height: 20px;
	background-color: #ffffff;
	border-radius: 50%;
	box-sizing: border-box;
	z-index: 1;
	box-shadow: 0 0 0 4px var(--theRed);
}
.pulsing-circle::after {
	content: '';
	position: absolute;
	top: 0;
	left: 0;
	width: 100%;
	height: 100%;
	box-shadow: 0 0 0 0 rgba(0, 175, 255, 0.7);
	border-radius: 50%;
	animation: pulse 6s infinite;
	z-index: -1;
}

@keyframes pulse {
	0% { transform: scale(.5); box-shadow: 0 0 10px 0 rgba(255, 255, 255, 1); }
	100% { transform: scale(4); box-shadow: 0 0 10px 15px rgba(255, 255, 255, 0); }
}

.start-marker, .end-marker { width: 12px; height: 12px; border-radius: 50%; z-index: 11; }
.start-marker { border: 0px solid white; background-color: rgba(77, 175, 74, 0); }
.end-marker { border: 2px solid rgb(25, 61, 159); background-color: #f5ede1; }
</style>
</head>
<body>

<div id="map"></div>

<div id="controls" class="ui-panel" style="<?php echo $admin_style; ?>">
	<h3>🚤 Multi-Waypoint Planner</h3>

	<form id="route-form">
		<label>Route Waypoints:</label>
		<div id="waypoints-container">
			<!-- Waypoints worden hier dynamisch toegevoegd -->
		</div>
		<button type="button" id="add-waypoint-btn">+ Waypoint Toevoegen</button>

		<label class="checkbox-label">
			<input type="checkbox" id="loop-checkbox">
			Loop (terug naar start)
		</label>

		<label for="departure-time">Vertrektijd:</label>
		<input type="datetime-local" id="departure-time" value="<?php echo $datetime_local_default; ?>">

		<button type="submit" id="plan-route-btn">🗺️ Plan Route</button>
	</form>

	<div id="status">
		<div id="sim_status">Status: -</div>
		<div id="position">Positie: -</div>
		<div id="destination">Bestemming: -</div>
		<div id="last-update">Laatste update: -</div>
	</div>
</div>

<script>
const themeUri = '<?php echo $theme_uri; ?>';
const siteUrl = '<?php echo $site_url; ?>';
const harborLocations = <?php echo json_encode($locations); ?>;
const activeTrip = <?php echo json_encode($activeTrip); ?>;
const initialStatus = <?php echo json_encode($lastStatus); ?>;

let map;
let shipMarker = null, startMarker = null, endMarker = null;
let pollingInterval = null;

// === WAYPOINT MANAGEMENT ===
let waypoints = [];

function formatLocationName(name) {
	if (!name) return '';
	let formatted = name.charAt(0).toUpperCase() + name.slice(1);
	return formatted.replace(/([a-z])([A-Z])/g, '$1 $2');
}

function createWaypointSelect(selectedValue = '') {
	const select = document.createElement('select');
	select.className = 'waypoint-select';

	const defaultOption = document.createElement('option');
	defaultOption.value = '';
	defaultOption.textContent = '-- Kies locatie --';
	select.appendChild(defaultOption);

	harborLocations.forEach(loc => {
		const option = document.createElement('option');
		option.value = loc;
		option.textContent = formatLocationName(loc);
		if (loc === selectedValue) option.selected = true;
		select.appendChild(option);
	});

	return select;
}

function renderWaypoints() {
	const container = document.getElementById('waypoints-container');
	container.innerHTML = '';

	waypoints.forEach((waypoint, index) => {
		const item = document.createElement('div');
		item.className = 'waypoint-item';

		const number = document.createElement('span');
		number.className = 'waypoint-number';
		number.textContent = `${index + 1}.`;

		const select = createWaypointSelect(waypoint);
		select.addEventListener('change', (e) => {
			waypoints[index] = e.target.value;
		});

		const controls = document.createElement('div');
		controls.className = 'waypoint-controls';

		// Pijltje omhoog (behalve eerste)
		if (index > 0) {
			const upBtn = document.createElement('button');
			upBtn.className = 'btn-small';
			upBtn.textContent = '↑';
			upBtn.type = 'button';
			upBtn.onclick = () => moveWaypoint(index, -1);
			controls.appendChild(upBtn);
		}

		// Pijltje omlaag (behalve laatste)
		if (index < waypoints.length - 1) {
			const downBtn = document.createElement('button');
			downBtn.className = 'btn-small';
			downBtn.textContent = '↓';
			downBtn.type = 'button';
			downBtn.onclick = () => moveWaypoint(index, 1);
			controls.appendChild(downBtn);
		}

		// Verwijderen (minimaal 2 waypoints)
		if (waypoints.length > 2) {
			const removeBtn = document.createElement('button');
			removeBtn.className = 'btn-small btn-danger';
			removeBtn.textContent = '✕';
			removeBtn.type = 'button';
			removeBtn.onclick = () => removeWaypoint(index);
			controls.appendChild(removeBtn);
		}

		item.appendChild(number);
		item.appendChild(select);
		item.appendChild(controls);
		container.appendChild(item);
	});
}

function addWaypoint() {
	waypoints.push('');
	renderWaypoints();
}

function removeWaypoint(index) {
	if (waypoints.length > 2) {
		waypoints.splice(index, 1);
		renderWaypoints();
	}
}

function moveWaypoint(index, direction) {
	const newIndex = index + direction;
	if (newIndex >= 0 && newIndex < waypoints.length) {
		[waypoints[index], waypoints[newIndex]] = [waypoints[newIndex], waypoints[index]];
		renderWaypoints();
	}
}

// Initialiseer met 2 lege waypoints
waypoints = ['', ''];
renderWaypoints();

document.getElementById('add-waypoint-btn').addEventListener('click', addWaypoint);

// === ROUTE PLANNING ===
document.getElementById('route-form').addEventListener('submit', async (e) => {
	e.preventDefault();

	// Filter lege waypoints
	const filledWaypoints = waypoints.filter(w => w !== '');

	if (filledWaypoints.length < 2) {
		alert('Kies minimaal 2 locaties');
		return;
	}

	const departureTime = document.getElementById('departure-time').value;
	const isLoop = document.getElementById('loop-checkbox').checked;
	const planBtn = document.getElementById('plan-route-btn');

	planBtn.disabled = true;
	planBtn.textContent = 'Planning...';

	try {
		const response = await fetch(`${themeUri}/planRoute.php`, {
			method: 'POST',
			headers: {'Content-Type': 'application/json'},
			body: JSON.stringify({
				waypoints: filledWaypoints,
				departure_time: departureTime ? Math.floor(new Date(departureTime).getTime() / 1000) : Math.floor(Date.now() / 1000),
				is_loop: isLoop
			})
		});

		const data = await response.json();

		if (data.success) {
			alert(data.message);
			// Start polling voor updates
			if (pollingInterval) clearInterval(pollingInterval);
			pollingInterval = setInterval(pollServer, 5000);
			await pollServer();
		} else {
			alert('Fout: ' + data.message);
		}
	} catch (error) {
		console.error('API Fout:', error);
		alert('Netwerkfout bij plannen route');
	} finally {
		planBtn.disabled = false;
		planBtn.textContent = '🗺️ Plan Route';
	}
});

// === MAP & POLLING (simplified) ===
async function pollServer() {
	try {
		const statusRes = await fetch(`${themeUri}/bootStatus.json?v=${Date.now()}`);
		if (statusRes.ok) {
			const status = await statusRes.json();
			updateStatusDisplay(status);
			updateShipMarker(status);
		}
	} catch (error) {
		console.error("Poll Server Error:", error);
	}
}

function updateShipMarker(status) {
	const truePos = status.currentPosition;
	if (truePos && Array.isArray(truePos) && truePos.length === 2) {
		if (shipMarker) {
			shipMarker.setLngLat(truePos);
		} else {
			const container = document.createElement('div');
			container.className = 'ship-marker-container';
			const circleEl = document.createElement('div');
			circleEl.className = 'pulsing-circle';
			container.appendChild(circleEl);
			const arrowEl = document.createElement('div');
			arrowEl.className = 'ship-arrow';
			container.appendChild(arrowEl);
			shipMarker = new maplibregl.Marker({element: container}).setLngLat(truePos).addTo(map);
		}
		const arrowEl = shipMarker.getElement().querySelector('.ship-arrow');
		if (arrowEl) arrowEl.style.display = (status.status === 'en_route') ? 'block' : 'none';
		if (typeof status.bearing !== 'undefined') shipMarker.setRotation(status.bearing);
	}
}

function updateStatusDisplay(st) {
	document.getElementById('sim_status').textContent = `Status: ${st.message || '-'}`;
	document.getElementById('position').textContent = `Positie: ${st.currentPosition ? `${st.currentPosition[1].toFixed(4)}, ${st.currentPosition[0].toFixed(4)}` : '-'}`;
	document.getElementById('destination').textContent = `Bestemming: ${st.targetHarbor || '-'}`;
	document.getElementById('last-update').textContent = `Update: ${st.lastUpdate ? new Date(st.lastUpdate * 1000).toLocaleTimeString() : '-'}`;
}

// Initialiseer kaart
map = new maplibregl.Map({
	container: 'map',
	style: `${themeUri}/k1v3qyb.json`,
	center: [6, 53.4],
	zoom: 7
});

map.on('load', () => {
	console.log('✅ Kaart geladen');
	if (initialStatus) {
		updateStatusDisplay(initialStatus);
		updateShipMarker(initialStatus);
		if (initialStatus.status !== 'arrived') {
			pollingInterval = setInterval(pollServer, 5000);
		}
	}
});
</script>

</body>
</html>
<?php } ?>
