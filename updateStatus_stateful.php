<?php
// --- Stateful Simulation Engine: updateStatus_stateful.php ---

require_once 'tide_functions.php';

// --- Constanten ---
define('BOAT_SPEED_KMH', 18);
define('ROUTES_PATH', __DIR__ . '/routes');
define('PROXIMITY_MARGIN_METERS', 75);

// --- Hulpfuncties ---
function getDistance($lat1, $lon1, $lat2, $lon2) {
	$r = 6371; $dLat = deg2rad($lat2 - $lat1); $dLon = deg2rad($lon2 - $lon1);
	$a = sin($dLat / 2) * sin($dLat / 2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);
	return ($r * (2 * atan2(sqrt($a), sqrt(1 - $a)))) * 1000;
}

function getBearing($lat1, $lon1, $lat2, $lon2) {
	$lonDelta = deg2rad($lon2 - $lon1);
	$lat1Rad = deg2rad($lat1);
	$lat2Rad = deg2rad($lat2);
	$y = sin($lonDelta) * cos($lat2Rad);
	$x = cos($lat1Rad) * sin($lat2Rad) - sin($lat1Rad) * cos($lat2Rad) * cos($lonDelta);
	$brng = rad2deg(atan2($y, $x));
	return ($brng + 360) % 360;
}

function appendToLog(array $eventData) {
	$logFile = __DIR__ . '/logboek.json';
	$log = file_exists($logFile) ? json_decode(file_get_contents($logFile), true) : [];

	$lastEntry = end($log);
	if ($lastEntry && isset($lastEntry['event']) && $lastEntry['event'] === $eventData) {
		return;
	}

	$log[] = ['time' => time(), 'event' => $eventData];
	file_put_contents($logFile, json_encode($log, JSON_PRETTY_PRINT));
}

function isPointInPolygon($point, $geometry) {
	$longitude = $point[0]; $latitude = $point[1];
	$polygons = [];
	if ($geometry['type'] === 'Polygon') $polygons[] = $geometry['coordinates'];
	elseif ($geometry['type'] === 'MultiPolygon') $polygons = $geometry['coordinates'];

	foreach ($polygons as $polygon) {
		$boundary = $polygon[0];
		$isInside = false;
		$vertices = count($boundary);
		$j = $vertices - 1;
		for ($i = 0; $i < $vertices; $j = $i++) {
			$vertexI = $boundary[$i]; $vertexJ = $boundary[$j];
			if ((($vertexI[1] > $latitude) != ($vertexJ[1] > $latitude)) && ($longitude < ($vertexJ[0] - $vertexI[0]) * ($latitude - $vertexI[1]) / ($vertexJ[1] - $vertexI[1]) + $vertexI[0])) {
				$isInside = !$isInside;
			}
		}
		if ($isInside) return true;
	}
	return false;
}

function getPolygonCentroid(array $polygon) {
	if (isset($polygon[0][0][0]) && is_array($polygon[0][0][0])) {
		$coordinates = $polygon[0][0];
	} else {
		$coordinates = $polygon[0];
	}

	$numVertices = count($coordinates);
	if ($numVertices === 0) return [0, 0];

	$totalLat = 0;
	$totalLon = 0;
	foreach ($coordinates as $vertex) {
		$totalLon += $vertex[0];
		$totalLat += $vertex[1];
	}
	return [$totalLon / $numVertices, $totalLat / $numVertices];
}

function normalizeWaterName(string $name): string {
	$lowerName = strtolower($name);
	if (str_contains($lowerName, 'waddenzee') || str_contains($lowerName, 'wattenmeer')) return 'Waddenzee';
	if (str_contains($lowerName, 'noordzee')) return 'Noordzee';
	return $name;
}

function findWaterBodyName($currentPos, $waterFeatures) {
	if (!$currentPos) return 'Onbekend';

	// STAP 1: Vind de waternaam waar de boot zich IN bevindt en het TYPE
	$matches = [];
	foreach ($waterFeatures as $feature) {
		if (isset($feature['geometry']) && isPointInPolygon($currentPos, $feature['geometry'])) {
			$matches[] = $feature['properties'];
		}
	}

	$baseWaterName = 'Onbekend Water';
	$baseWaterType = null;

	if (!empty($matches)) {
		$priorityOrder = [
			'fairway' => null, 'harbour_basin' => null, 'canal' => null,
			'river' => null, 'riverbank' => null, 'bay' => null, 'tidalflat' => null,
			'sea' => null, 'water' => null
		];

		foreach ($matches as $match) {
			$name = $match['name'] ?? null;
			if (!$name) continue;

			$type = $match['waterway'] ?? $match['natural'] ?? $match['seamark:type'] ?? null;
			if ($type === 'wetland' && isset($match['wetland']) && $match['wetland'] === 'tidalflat') {
				$type = 'tidalflat';
			}

			if (array_key_exists($type, $priorityOrder) && $priorityOrder[$type] === null) {
				$priorityOrder[$type] = $name;
			}
		}

		foreach ($priorityOrder as $type => $name) {
			if ($name !== null) {
				$baseWaterName = normalizeWaterName($name);
				$baseWaterType = $type;
				break;
			}
		}

		if ($baseWaterName === 'Onbekend Water' && isset($matches[0]['name'])) {
			$baseWaterName = normalizeWaterName($matches[0]['name']);
		}
	}

	// STAP 2: DEFINITIEVE PRIORITEITSREGEL
	if ($baseWaterType === 'fairway') {
		return $baseWaterName;
	}

	// STAP 3: NABIJHEIDSCHECK (alleen als we NIET in een vaargeul zijn)
	$closestTidalFlat = null;
	$minDistance = PHP_INT_MAX;

	foreach ($waterFeatures as $feature) {
		$properties = $feature['properties'];
		$type = $properties['wetland'] ?? null;

		if ($type === 'tidalflat' && isset($properties['name'])) {
			if (isset($feature['geometry']['coordinates'])) {
				$centroid = getPolygonCentroid($feature['geometry']['coordinates']);
				$distance = getDistance($currentPos[1], $currentPos[0], $centroid[1], $centroid[0]);

				if ($distance < $minDistance) {
					$minDistance = $distance;
					$closestTidalFlat = $properties['name'];
				}
			}
		}
	}

	// STAP 4: KIES DE BESTE NAAM (als vaargeul niet van toepassing was)
	if ($closestTidalFlat && $minDistance < PROXIMITY_MARGIN_METERS) {
		return normalizeWaterName($closestTidalFlat);
	}

	return $baseWaterName;
}

// --- Hoofdlogica ---
$now = time();
$statusFile = __DIR__ . '/bootStatus.json';
if (!file_exists($statusFile)) die("Geen actieve reis.");
$status = json_decode(file_get_contents($statusFile), true);

$water_files = [__DIR__ . '/waters.json', __DIR__ . '/waters2.json', __DIR__ . '/waters3.json'];
$all_water_features = [];
foreach ($water_files as $file) {
	if (file_exists($file)) {
		$data = json_decode(file_get_contents($file), true);
		if (isset($data['features']) && is_array($data['features'])) {
			$all_water_features = array_merge($all_water_features, $data['features']);
		}
	}
}

if ($status['status'] === 'arrived') die("Reis al voltooid.");

if ($status['status'] === 'in_harbor') {
	$scheduledDepartureTime = $status['scheduledDepartureTime'] ?? $status['lastUpdate'];
	if ($now < $scheduledDepartureTime) {
		$status['message'] = "Wacht, huidige tijd (" . date('H:i', $now) . ") is voor gepland vertrek (" . date('H:i', $scheduledDepartureTime) . ").";
	} else {
		// Check getijde...
		echo "DEBUG: Voorbij tijdcheck, start havenlogica om " . date('H:i:s') . "\n";
		$legIndex = $status['currentLegIndex'];
		if ($legIndex >= count($status['path']) - 1) {
			$status['status'] = 'arrived';
			$status['message'] = 'Bestemming bereikt.';
			appendToLog(["type" => "final_arrival", "location" => $status['currentPort']]);
		} else {
			$startHarbor = $status['path'][$legIndex];
			$endHarbor = $status['path'][$legIndex + 1];
			$routeFilePath = null;
			$fileNameFwd = ROUTES_PATH . "/{$startHarbor}-{$endHarbor}.json";
			$fileNameBwd = ROUTES_PATH . "/{$endHarbor}-{$startHarbor}.json";
			if (file_exists($fileNameFwd)) $routeFilePath = $fileNameFwd;
			elseif (file_exists($fileNameBwd)) $routeFilePath = $fileNameBwd;

			if (!$routeFilePath) {
				$status['message'] = "FOUT: Routebestand niet gevonden.";
			} else {
				$routeData = json_decode(file_get_contents($routeFilePath), true);
				$isShallow = $routeData['features'][0]['properties']['shallow'] ?? false;

				if ($isShallow && isLowTide($now, $startHarbor)) {
					$status['message'] = "Wacht in {$startHarbor} op hoogwater.";
					appendToLog(["type" => "tide_wait", "location" => $startHarbor]);
				} else {
					// Vertrek!
					echo "DEBUG: Zou nu status naar 'en_route' moeten zetten om " . date('H:i:s') . "\n";
					$status['status'] = 'en_route';
					$lineString = current(array_filter($routeData['features'], fn($f) => $f['geometry']['type'] === 'LineString'));
					$coordinates = $lineString['geometry']['coordinates'];
					if (str_contains($routeFilePath, "{$endHarbor}-{$startHarbor}.json")) {
						$coordinates = array_reverse($coordinates);
					}

					$legDistanceKm = 0;
					for ($j = 0; $j < count($coordinates) - 1; $j++) {
						$legDistanceKm += (getDistance($coordinates[$j][1], $coordinates[$j][0], $coordinates[$j+1][1], $coordinates[$j+1][0]) / 1000);
					}

					$legDurationSeconds = (BOAT_SPEED_KMH > 0) ? (int)(($legDistanceKm / BOAT_SPEED_KMH) * 3600) : 0;

					$status['departureTime'] = $now;
					$status['eta'] = $now + $legDurationSeconds;
					$status['legCoordinates'] = $coordinates;
					$status['currentPosition'] = $coordinates[0];
					$status['currentWater'] = findWaterBodyName($coordinates[0], $all_water_features);
					$status['baseSpeedKmh'] = BOAT_SPEED_KMH;
					$status['message'] = "Varend van {$startHarbor} naar {$endHarbor}.";
					appendToLog(["type" => "departure", "location" => $startHarbor, "destination" => $endHarbor]);
				}
			}
		}
	}
}
elseif ($status['status'] === 'en_route') {
	$departureTime = $status['departureTime'];
	$eta = $status['eta'];
	if ($now >= $eta) {
		$legIndex = $status['currentLegIndex'];
		$endHarbor = $status['path'][$legIndex + 1];
		$status['status'] = 'in_harbor';
		$status['currentPort'] = $endHarbor;
		$status['currentLegIndex'] = $legIndex + 1;
		$status['scheduledDepartureTime'] = $now;
		$status['currentPosition'] = end($status['legCoordinates']);
		$status['currentWater'] = findWaterBodyName($status['currentPosition'], $all_water_features);
		$status['baseSpeedKmh'] = 0;
		$status['message'] = "Aangekomen in {$endHarbor}.";
		unset($status['departureTime'], $status['eta'], $status['legCoordinates']);
		appendToLog(["type" => "arrival", "location" => $endHarbor]);
	} else {
		$elapsed = $now - $departureTime;
		$totalDuration = $eta - $departureTime;
		$progress = ($totalDuration > 0) ? ($elapsed / $totalDuration) : 0;

		$coordinates = $status['legCoordinates'];
		$totalDistance = 0;
		for ($i = 0; $i < count($coordinates) - 1; $i++) {
			$totalDistance += getDistance($coordinates[$i][1], $coordinates[$i][0], $coordinates[$i+1][1], $coordinates[$i+1][0]);
		}

		$distanceTravelled = $totalDistance * $progress;
		$distanceCovered = 0;

		for ($i = 0; $i < count($coordinates) - 1; $i++) {
			$p1 = $coordinates[$i];
			$p2 = $coordinates[$i+1];
			$segmentDistance = getDistance($p1[1], $p1[0], $p2[1], $p2[0]);
			if ($distanceCovered + $segmentDistance >= $distanceTravelled) {
				$distanceIntoSegment = $distanceTravelled - $distanceCovered;
				$fractionIntoSegment = ($segmentDistance > 0) ? ($distanceIntoSegment / $segmentDistance) : 0;
				$lat = $p1[1] + $fractionIntoSegment * ($p2[1] - $p1[1]);
				$lon = $p1[0] + $fractionIntoSegment * ($p2[0] - $p1[0]);
				$status['currentPosition'] = [$lon, $lat];
				$status['bearing'] = getBearing($p1[1], $p1[0], $p2[1], $p2[0]);
				break;
			}
			$distanceCovered += $segmentDistance;
		}

		$status['baseSpeedKmh'] = BOAT_SPEED_KMH;

		$previousWater = $status['currentWater'] ?? 'Onbekend';
		$currentWater = findWaterBodyName($status['currentPosition'], $all_water_features);
		if ($currentWater !== 'Onbekend' && $currentWater !== $previousWater) {
			$status['currentWater'] = $currentWater;
			appendToLog(["type" => "water_change", "water" => $currentWater]);
		}
	}
}

$status['lastUpdate'] = $now;
$tempFile = $statusFile . '_temp';
echo "DEBUG: Huidige status vóór opslaan: " . $status['status'] . "\n";
file_put_contents($tempFile, json_encode($status, JSON_PRETTY_PRINT));
rename($tempFile, $statusFile);
echo "Status bijgewerkt.\n";
