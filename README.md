# Radio Getijd - Boot Tracker met Multi-Waypoint Routing

Een "oldskool" webapp (PHP/JS/HTML) voor het tracken van een boot die door de Waddenzee vaart, met audio verhalen die onderweg worden afgespeeld.

## 🚀 Nieuwe Features: Multi-Waypoint Routing

### Wat is nieuw?

**Voorheen:**
- Alleen A → B routes plannen
- Boot stopt na aankomst
- Handmatig opnieuw plannen nodig

**Nu:**
- ✅ Meerdere tussenstops plannen (A → B → C → D)
- ✅ Loop routes (rondvaarten die terugkeren naar start)
- ✅ Boot blijft automatisch doorvaren tussen alle stops
- ✅ Ideaal voor multi-dag simulaties zonder tussenkomst

### Hoe te gebruiken

1. **Open de multi-waypoint planner:**
   ```
   https://your-site.com/page-home-multi-waypoint/?admin=true&yolo=yis
   ```

2. **Plan een multi-stop route:**
   - Klik "+ Waypoint Toevoegen" om extra stops toe te voegen
   - Gebruik ↑↓ pijltjes om volgorde aan te passen
   - Klik ✕ om een stop te verwijderen (minimaal 2 vereist)
   - Check "Loop" om terug te keren naar de start
   - Stel vertrektijd in
   - Klik "🗺️ Plan Route"

3. **Voorbeeld routes:**
   ```
   Den Helder → Texel → Terschelling → Ameland → Schiermonnikoog

   Of een loop:
   Texel → Terschelling → Ameland → Texel (loop)
   ```

## 📂 Bestandsstructuur

```
/
├── functions.php              # WordPress theme functies + ACF REST API
├── style.css                  # Minimale CSS
├── page-home.php              # Originele single-route interface
├── page-home-multi-waypoint.php # ✨ NIEUW: Multi-waypoint interface
├── page-route_editor.php      # Visual editor voor route GeoJSON bestanden
│
├── planRoute.php              # ✨ AANGEPAST: Ondersteunt waypoints array + loops
├── updateStatus_stateful.php  # Cron job: boot simulatie engine
├── tide_functions.php         # Getijden berekeningen
├── StoryAudioManager.js       # Audio queue met crossfade jingles
│
├── routes/                    # GeoJSON route bestanden
│   ├── denHelder-texel.json
│   ├── texel-terschelling.json
│   ├── terschelling-ameland.json
│   └── ameland-schiermonnikoog.json
│
├── jingles/                   # MP3 jingles voor tussen verhalen
└── waters*.json               # Waterlichaam polygonen (optioneel)
```

## 🔧 Technische Details

### planRoute.php API

**Nieuw formaat (backwards compatible):**

```javascript
POST /planRoute.php

{
  "waypoints": ["denHelder", "texel", "terschelling", "ameland"],
  "is_loop": false,
  "departure_time": 1730400000
}
```

**Response:**

```json
{
  "success": true,
  "path": ["denHelder", "texel", "terschelling", "ameland"],
  "waypoints": ["denHelder", "texel", "terschelling", "ameland"],
  "message": "Multi-stop route succesvol gepland: Den Helder → Texel → Terschelling → Ameland"
}
```

**Oud formaat (nog steeds ondersteund):**

```javascript
{
  "start": "texel",
  "destination": "ameland"
}
```

### Hoe het werkt

1. **Frontend (page-home-multi-waypoint.php):**
   - Waypoint UI met dynamische lijst
   - Stuurt `waypoints` array naar API
   - Pollt elke 5s voor status updates

2. **Backend (planRoute.php):**
   - Gebruikt BFS algoritme om kortste pad te vinden tussen elk waypoint paar
   - Koppelt alle segmenten aan elkaar
   - Optioneel: voegt return segment toe voor loops
   - Schrijft `bootStatus.json` met complete pad

3. **Simulatie (updateStatus_stateful.php):**
   - Draait als cron job (bijv. elke minuut)
   - State machine: `in_harbor` → `en_route` → `in_harbor` → etc.
   - Gebruikt `currentLegIndex` om bij te houden waar de boot is in het pad
   - Checkt getijden voor ondiepe routes (`shallow: true`)
   - Blijft automatisch doorvaren tot alle waypoints bezocht zijn

4. **Audio (StoryAudioManager.js):**
   - Haalt verhalen op via WordPress REST API
   - Speelt verhalen af binnen boot radius
   - Crossfade met jingles tussen tracks

## ⚙️ Installatie

### Vereisten
- WordPress met ACF plugin
- PHP 7.4+
- Cron toegang

### Setup

1. **Installeer als WordPress theme**
2. **Configureer ACF fields op Posts:**
   - `location` (Google Maps field)
   - `sound` (URL field voor MP3)

3. **Maak een cron job:**
   ```bash
   * * * * * /usr/bin/php /path/to/theme/updateStatus_stateful.php
   ```

4. **Upload route GeoJSON bestanden naar `/routes/`**

5. **Optioneel: Upload jingles naar `/jingles/`**

### Route bestanden format

```json
{
  "type": "FeatureCollection",
  "features": [
    {
      "type": "Feature",
      "properties": {
        "shallow": false
      },
      "geometry": {
        "type": "LineString",
        "coordinates": [
          [lon, lat],
          [lon, lat]
        ]
      }
    }
  ]
}
```

**Belangrijk:**
- Bestandsnaam: `locatie1-locatie2.json` (exact matching met haven namen)
- `shallow: true` = boot wacht op hoogwater
- Coördinaten in `[longitude, latitude]` formaat

## 🎯 Use Cases

### 1. Week-lange rondreis
```
Plan: Texel → Vlieland → Terschelling → Ameland → Schiermonnikoog → Texel (loop)
Resultaat: Boot vaart 6 dagen lang automatisch, 24/7
```

### 2. Heen-en-terug reis
```
Plan: Den Helder → Texel → Terschelling
+ separate route: Terschelling → Texel → Den Helder
```

### 3. Eilandhoppen
```
Plan: Texel → Vlieland → Terschelling
Met 2-4 uur stops in elke haven
```

## 🐛 Debug

Enable debug output in `updateStatus_stateful.php`:
```php
echo "DEBUG: Status: " . $status['status'] . "\n";
```

Check status handmatig:
```bash
php updateStatus_stateful.php
cat bootStatus.json
cat logboek.json
```

## 📊 Status Fields

```json
{
  "path": ["texel", "terschelling", "ameland"],
  "waypoints": ["texel", "terschelling", "ameland"],
  "is_loop": false,
  "currentLegIndex": 0,
  "currentPort": "texel",
  "targetHarbor": "ameland",
  "status": "en_route",
  "currentPosition": [5.22, 53.42],
  "bearing": 45.6,
  "baseSpeedKmh": 18,
  "lastUpdate": 1730400000
}
```

## 🚢 Boot Snelheid

Aanpassen in `updateStatus_stateful.php`:
```php
define('BOAT_SPEED_KMH', 18); // Standaard: 18 km/u (~10 knopen)
```

## 🌊 Getijden

- Gebaseerd op Cuxhaven data (`tides_cuxhaven.json`)
- Geïnterpoleerd voor andere havens o.b.v. longitude
- Laagwater window: ±1.5 uur

Havens in systeem:
- denHelder, texel, vlieland, terschelling, harlingen
- ameland, schiermonnikoog, borkum, norderney
- cuxhaven, esbjerg

## 📝 TODO

- [ ] Drag-and-drop voor waypoints in plaats van pijltjes
- [ ] Visual route preview op kaart voordat je plant
- [ ] Schat totale reisduur
- [ ] Pause/resume functionaliteit
- [ ] Export route als GPX

## 📄 Licentie

Oldskool code, oldskool freedom. Doe ermee wat je wilt. 🚤
