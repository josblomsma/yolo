<?php

/**
 * Berekent de geïnterpoleerde getijdencorrectie in seconden voor een specifieke haven.
 *
 * @param string $harbor De naam van de haven.
 * @return int De tijdscorrectie in seconden t.o.v. Cuxhaven.
 */
function get_tide_offset_for_harbor(string $harbor): int {
	// Coördinaten van de referentiepunten
	$ref_den_helder = ['lon' => 4.76, 'offset_hours' => -1.0];
	$ref_esbjerg = ['lon' => 8.45, 'offset_hours' => 1.5];

	// Geschatte coördinaten van de havens. Breid deze lijst uit indien nodig.
	$harbor_coordinates = [
		'denHelder' => ['lon' => 4.76],
		'texel' => ['lon' => 4.79],
		'vlieland' => ['lon' => 5.07],
		'terschelling' => ['lon' => 5.22],
		'harlingen' => ['lon' => 5.41],
		'ameland' => ['lon' => 5.64],
		'schiermonnikoog' => ['lon' => 6.16],
		'borkum' => ['lon' => 6.66],
		'norderney' => ['lon' => 7.15],
		'cuxhaven' => ['lon' => 8.71],
		'esbjerg' => ['lon' => 8.45]
	];

	if (!isset($harbor_coordinates[$harbor])) {
		return 0;
	}

	$harbor_lon = $harbor_coordinates[$harbor]['lon'];

	$lon_span = $ref_esbjerg['lon'] - $ref_den_helder['lon'];
	$time_span_hours = $ref_esbjerg['offset_hours'] - $ref_den_helder['offset_hours'];

	if ($lon_span == 0) {
		return (int)($ref_den_helder['offset_hours'] * 3600);
	}

	$harbor_position_in_span = $harbor_lon - $ref_den_helder['lon'];
	$proportion = $harbor_position_in_span / $lon_span;
	$proportion = max(0, min(1, $proportion));
	$interpolated_offset_hours = $ref_den_helder['offset_hours'] + ($proportion * $time_span_hours);

	return (int)($interpolated_offset_hours * 3600);
}

/**
 * Controleert of het op een gegeven tijdstip laagwater is voor een specifieke haven.
 *
 * @param int $timestamp Het te controleren tijdstip (Unix timestamp).
 * @param string $harbor De naam van de haven van vertrek.
 * @return bool True als het laagwater is, anders false.
 */
function isLowTide(int $timestamp, string $harbor): bool {
	$tide_data_file = __DIR__ . '/tides_cuxhaven.json';
	if (!file_exists($tide_data_file)) {
		return false;
	}

	$tides = json_decode(file_get_contents($tide_data_file), true);
	if (empty($tides)) {
		return false;
	}

	$time_offset_seconds = get_tide_offset_for_harbor($harbor);
	$low_tide_window_seconds = 1.5 * 3600;

	$closest_low_tide_time = null;
	$smallest_diff = PHP_INT_MAX;

	foreach ($tides as $tide_event) {
		if ($tide_event['event'] === 'Laagwater') {
			$cuxhaven_tide_time = strtotime($tide_event['time']);
			$local_tide_time = $cuxhaven_tide_time + $time_offset_seconds;
			$diff = abs($timestamp - $local_tide_time);

			if ($diff < $smallest_diff) {
				$smallest_diff = $diff;
				$closest_low_tide_time = $local_tide_time;
			}
		}
	}

	if ($closest_low_tide_time === null) {
		return false;
	}

	$low_tide_start = $closest_low_tide_time - $low_tide_window_seconds;
	$low_tide_end = $closest_low_tide_time + $low_tide_window_seconds;

	return ($timestamp >= $low_tide_start && $timestamp <= $low_tide_end);
}
