# Reihenfolge der Tagesverläufe im Live-Dashboard – Kurzentwurf

Stand 12.12.2026, mit Frank abgestimmt („na wie Live Dashboard Reihenfolge
Kacheln“, „Am besten dort sieht man nur die, die man auch aktiviert hat“).

## Warum

Die Tagesverläufe (24-h-Diagramme unter den Kacheln von `[naws_live]`) stehen
in einer im Code festen Reihenfolge. Die Liste „Live Dashboard — Card Order“
sortiert nur die Kacheln. Der Schalter je Verlauf ist ein unbeschriftetes
Kurven-Symbol neben dem Kachel-Schalter und wird übersehen; sein Tooltip ist
fest deutsch.

## Vorgehen (Approaches)

- **Eigene Liste wie „Card Order“ (gewählt):** gleiche Bedienung, getrennt
  sortierbar.
- Verläufe folgen der Kachel-Reihenfolge: keine neue Liste, aber nicht getrennt
  ordnenbar – von Frank nicht gewählt.
- Schalter in die neue Liste verlegen: zwei Orte für dieselbe Sache vermieden,
  aber anders als bei den Kacheln – nicht gewählt.

## Entwurf

- Neue Liste „Live Dashboard — Chart Order“ auf der Seite Live-Dashboard,
  Bedienung wie „Card Order“ (Griff, Ziehen, Speichern mit dem Knopf der Seite).
- Anordnung (Frank 12.12.): oben „Card Order“ und die neue Liste nebeneinander,
  darunter „Jahresvergleich — Diagramme“ (volle Breite). Schmale Fenster: alles
  untereinander.
- Sichtbar sind nur Verläufe, die das Dashboard zeichnet: Modul vorhanden und
  eingeschaltet, Kachel sichtbar, Verlauf eingeschaltet. Ausgeblendete behalten
  ihren Platz (Zeile bleibt im Formular, versteckt) – wie bei „Card Order“.
  Schaltet man oben etwas um, erscheint/verschwindet die Zeile sofort.
- Innenmodule: Temperatur, Feuchte, CO₂ je Raum einzeln sortierbar.
- An/Aus bleibt beim Modul; das Kurven-Symbol bekommt die sichtbare Beschriftung
  „Trend“ (de „Verlauf“), Tooltip über gettext.
- Neue Verläufe (z. B. neues Raummodul) kommen ans Ende.
- Option `naws_live_chart_order`; im Export/Import der Anzeige-Einstellungen
  wie die beiden vorhandenen Reihenfolgen.
- Neue Texte über gettext, de/nb.
- Commits auf `brightsky-radar` (selber Release).
