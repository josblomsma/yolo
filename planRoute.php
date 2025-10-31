<?php
// --- Route Planner: planRoute.php ---

// Hulpfunctie om locatienamen te formatteren (bijv. 'denHelder' -> 'Den Helder')
function formatLocationName(string $name): string {
	$result = preg_replace('/([A-Z])/', ' $1', $name);
	return ucfirst($result);
}

function findShortestPath($graph, $start, $end) {
	$queue = new SplQueue();
	$queue->enqueue([$start]);
	$visited = [$start => true];
	$paths = [$start => [$start]];

	while (!$queue->isEmpty()) {
		$path = $queue->dequeue();
		$currentNode = end($path);

		if ($currentNode === $end) {
			return $path;
		}

		if (!isset($graph[$currentNode])) continue;

		foreach ($graph[$currentNode] as $neighbor) {
			if (!isset($visited[$neighbor])) {
				$visited[$neighbor] = true;
				$newPath = $path;
				$newPath[] = $neighbor;
				$paths[$neighbor] = $newPath;
				$queue->enqueue($newPath);
			}
		}
	}
	return null;
}

function appendToLog($startTime, $startNode, $endNode) {
	$logFile = __DIR__ . '/logboek.json';
	// --- AANGEPAST: Lees het bestaande logboek in, in plaats van het te legen ---
	$log = file_exists($logFile) ? json_decode(file_get_contents($logFile), true) : [];

	$startFormatted = formatLocationName($startNode);
	$endFormatted = formatLocationName($endNode);
	$logText = "Nieuwe reis gepland: {$startFormatted} naar {$endFormatted}";

	$log[] = [
		'time' => time(),
		'event' => [
			"type" => "divider",
			"text" => $logText
		]
	];

	file_put_contents($logFile, json_encode($log, JSON_PRETTY_PRINT));
}

header('Content-Type: application/json');
$input = json_decode(file_get_contents('php://input'), true);

// NIEUW: Ondersteuning voor waypoints array
$waypoints = $input['waypoints'] ?? null;
$departure_time = $input['departure_time'] ?? time();
$is_loop = $input['is_loop'] ?? false;

// Backwards compatibility: als oude format gebruikt wordt (start/destination)
if (!$waypoints && isset($input['start']) && isset($input['destination'])) {
	$waypoints = [$input['start'], $input['destination']];
}

if (!$waypoints || !is_array($waypoints) || count($waypoints) < 2) {
	echo json_encode(['success' => false, 'message' => 'Minimaal 2 waypoints vereist.']);
	exit;
}

// Verwijder duplicaten die direct naast elkaar staan
$cleaned_waypoints = [$waypoints[0]];
for ($i = 1; $i < count($waypoints); $i++) {
	if ($waypoints[$i] !== $waypoints[$i-1]) {
		$cleaned_waypoints[] = $waypoints[$i];
	}
}
$waypoints = $cleaned_waypoints;

if (count($waypoints) < 2) {
	echo json_encode(['success' => false, 'message' => 'Waypoints moeten verschillend zijn.']);
	exit;
}

// Bouw de graph
$routes_dir = 'routes/';
$files = glob($routes_dir . '*.json');
$graph = [];

foreach ($files as $file) {
	$filename = pathinfo($file, PATHINFO_FILENAME);
	[$loc1, $loc2] = explode('-', $filename);
	$graph[$loc1][] = $loc2;
	$graph[$loc2][] = $loc1;
}

// NIEUW: Bouw het complete pad door alle waypoints
$complete_path = [];
for ($i = 0; $i < count($waypoints) - 1; $i++) {
	$segment_path = findShortestPath($graph, $waypoints[$i], $waypoints[$i + 1]);

	if (!$segment_path) {
		echo json_encode([
			'success' => false,
			'message' => "Geen route gevonden tussen " . formatLocationName($waypoints[$i]) . " en " . formatLocationName($waypoints[$i + 1])
		]);
		exit;
	}

	// Voeg segment toe, maar vermijd duplicaten op de naad
	if (empty($complete_path)) {
		$complete_path = $segment_path;
	} else {
		// Sla het eerste element over (is gelijk aan laatste element van vorige segment)
		$complete_path = array_merge($complete_path, array_slice($segment_path, 1));
	}
}

// NIEUW: Als loop gewenst, voeg terug naar start toe
if ($is_loop && $complete_path[0] !== end($complete_path)) {
	$loop_segment = findShortestPath($graph, end($complete_path), $complete_path[0]);
	if ($loop_segment && count($loop_segment) > 1) {
		$complete_path = array_merge($complete_path, array_slice($loop_segment, 1));
	}
}

if ($complete_path) {
	$statusFile = __DIR__ . '/bootStatus.json';
	$initialStatus = [
		'path' => $complete_path,
		'waypoints' => $waypoints,
		'is_loop' => $is_loop,
		'currentLegIndex' => 0,
		'currentPort' => $complete_path[0],
		'targetHarbor' => end($complete_path),
		'status' => 'in_harbor',
		'message' => 'Reis gepland. Wacht op vertrek.',
		'lastUpdate' => time(),
		'scheduledDepartureTime' => $departure_time
	];
	file_put_contents($statusFile, json_encode($initialStatus, JSON_PRETTY_PRINT));

	// Log met waypoints
	$waypoint_names = array_map('formatLocationName', $waypoints);
	$route_description = implode(' → ', $waypoint_names);
	if ($is_loop) $route_description .= ' (loop)';

	$logFile = __DIR__ . '/logboek.json';
	$log = file_exists($logFile) ? json_decode(file_get_contents($logFile), true) : [];
	$log[] = [
		'time' => time(),
		'event' => [
			"type" => "divider",
			"text" => "Nieuwe reis gepland: {$route_description}"
		]
	];
	file_put_contents($logFile, json_encode($log, JSON_PRETTY_PRINT));

	echo json_encode([
		'success' => true,
		'path' => $complete_path,
		'waypoints' => $waypoints,
		'message' => 'Multi-stop route succesvol gepland: ' . $route_description
	]);
} else {
	echo json_encode(['success' => false, 'message' => 'Kon geen volledig pad bepalen.']);
}
