# Bright Sky – Messung auf dev (12.12.2026)

Server dev.frank-neumann.de, PHP 8.5.13, memory_limit 512M, gemessen per `novamira/execute-php`, Mittelpunkt 51.35/12.37 (Leipzig).
Abfrage `https://api.brightsky.dev/radar?lat=…&lon=…&distance=D&date=<Basis−75 min>&last_date=<Basis+135 min>`, D = halbe Kastendiagonale am Boden + 10 %.

| Kasten | distance (m) | HTTP | Dauer | Antwort | Datensätze | Spitze Body | Spitze json_decode | Spitze + ein Gitter entpackt |
|---|---|---|---|---|---|---|---|---|
| 150 km | 116 673 | 200 | 0,21 s | 70 KB | 41 | 0,2 MB | 0,3 MB | 0,5 MB |
| 300 km | 233 346 | 200 | 0,24 s | 567 KB | 41 | 1,7 MB | 1,8 MB | 2,6 MB |
| 600 km | 466 691 | 200 | 0,37 s | 2 848 KB | 41 | 8,4 MB | 8,5 MB | 11,5 MB* |

\* inklusive eines `unpack('v*')`-Arrays aus dem Messskript; das Plugin liest Werte einzeln per `unpack('v', $grid, $offset)`, das entpackte Gitter selbst ist 1,5 MB.

41 Datensätze = 5-min-Takt von Basis−75 min bis Basis+125 min (letzte gemessene Zeit lag bei der Messung 5 min nach der Raster-Basis; danach Vorschau).

## Aufbau der Antwort (weicht vom Plan ab)

- `bbox` steht **einmal oben** in der Antwort, nicht je Datensatz. Oben außerdem `geometry` (Polygon) und `latlon_position` {x, y} (Lage des angefragten Punkts im Ausschnitt, Spalte/Zeile ab `bbox`).
- `bbox` = [top, left, bottom, right] **einschließlich**: Zeilen = bottom − top + 1, Spalten = right − left + 1; Gitterlänge = Zeilen × Spalten × 2 Bytes (geprüft: 150 km 233×233, 600 km 933×850, Sylt 615×898).
- Je Datensatz nur `timestamp`, `source` (`RADARCOMP::RV::<ISO>` – bei Vorschau-Datensätzen die Zeit der zugrunde liegenden Messung), `precipitation_5`.
- Am Gitterrand wird `bbox` abgeschnitten (Sylt 600 km: [0, 0, 614, 897]) – Kartenpixel außerhalb → durchsichtig.
- Leipzig: bbox-Ursprung 440/600 + latlon_position 115,7/116,1 → Zeile 556, Spalte 716 (= Testwert aus der Demo).
- Kein Sonderwert für „keine Daten“ gesehen (Maximum 152, kein Wert ≥ 60000 in drei Ausschnitten).

## Festlegung

X = **600** (Antwort < 0,4 s, Spitze < 12 MB über Grundlast). `NAWS_Radar_Geo::KM_LIMITS['brightsky'] = [ 50, 600 ]`; eine km-Grenze unter 600 für Bright Sky entfällt.
