#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <Servo.h>

// Ajuster selon l'adresse réelle du backpack I2C (souvent 0x27 ou 0x3F).
LiquidCrystal_I2C lcd(0x27, 16, 2);
Servo barriere;

const byte TRIG[3] = {2, 4, 6};
const byte ECHO[3] = {3, 5, 7};
const byte PIN_IR = 8;
const byte PIN_SERVO = 9;
const byte PIN_LED = 10;

const int SEUIL_OCCUPATION_CM = 20; // A calibrer sur la maquette
const bool FC_ACTIF_BAS = true;     // Passer à false si le module est actif HIGH
const int ANGLE_FERME = 0;          // A calibrer mécaniquement
const int ANGLE_OUVERT = 90;        // A calibrer mécaniquement
const unsigned long INTERVALLE_CAPTEUR_MS = 60;
const unsigned long DELAI_FERMETURE_MS = 500;
const unsigned long OUVERTURE_MAX_MS = 10000;
const unsigned long INTERVALLE_LCD_MS = 1500;

float distance_P1 = -1, distance_P2 = -1, distance_P3 = -1;
bool place1_occupee = true, place2_occupee = true, place3_occupee = true;
byte stables[3] = {0, 0, 0};
int places_libres = 0;

enum EtatBarriere { FERMEE, OUVERTE };
EtatBarriere etatBarriere = FERMEE;
bool entreeArmee = true;
unsigned long ouvertureDepuis = 0;
unsigned long entreeLibreDepuis = 0;
bool entreeLibreChronometree = false;
unsigned long dernierAffichage = 0;
bool ecranComplet = false;

bool entreeActive() {
  int lecture = digitalRead(PIN_IR);
  return FC_ACTIF_BAS ? (lecture == LOW) : (lecture == HIGH);
}

float mesurerCm(byte index) {
  digitalWrite(TRIG[index], LOW);
  delayMicroseconds(3);
  digitalWrite(TRIG[index], HIGH);
  delayMicroseconds(10);
  digitalWrite(TRIG[index], LOW);
  // 25000 us = environ 4,3 m; zéro signifie absence d'écho.
  unsigned long duree = pulseIn(ECHO[index], HIGH, 25000UL);
  if (duree == 0) return -1.0;
  return (float)duree * 0.0343f / 2.0f;
}

void actualiserPlace(byte i, float d, bool &occupee) {
  if (d < 0) {
    // Sécurité : une mesure invalide ne rend jamais une place disponible.
    occupee = true;
    stables[i] = 0;
    return;
  }
  bool candidate = d < SEUIL_OCCUPATION_CM;
  bool memeEtat = (candidate == occupee);
  if (memeEtat) {
    stables[i] = 0;
  } else if (++stables[i] >= 2) {
    occupee = candidate;
    stables[i] = 0;
  }
}

void lirePlaces() {
  distance_P1 = mesurerCm(0);
  delay(INTERVALLE_CAPTEUR_MS);
  distance_P2 = mesurerCm(1);
  delay(INTERVALLE_CAPTEUR_MS);
  distance_P3 = mesurerCm(2);
  delay(INTERVALLE_CAPTEUR_MS);
  actualiserPlace(0, distance_P1, place1_occupee);
  actualiserPlace(1, distance_P2, place2_occupee);
  actualiserPlace(2, distance_P3, place3_occupee);
  places_libres = (!place1_occupee) + (!place2_occupee) + (!place3_occupee);
}

void ecrireLigne(byte ligne, const char *texte) {
  lcd.setCursor(0, ligne);
  byte n = 0;
  while (texte[n] && n < 16) { lcd.print(texte[n]); n++; }
  while (n++ < 16) lcd.print(' '); // efface les caractères résiduels, sans lcd.clear()
}

void afficher() {
  unsigned long maintenant = millis();
  if (maintenant - dernierAffichage < INTERVALLE_LCD_MS) return;
  dernierAffichage = maintenant;
  if (places_libres == 0) {
    ecranComplet = !ecranComplet;
    if (ecranComplet) {
      ecrireLigne(0, "PARKING COMPLET");
      ecrireLigne(1, "P1:O P2:O P3:O");
    } else {
      ecrireLigne(0, "P1:OCC P2:OCC");
      ecrireLigne(1, "P3:OCC LIBRE:0");
    }
  } else {
    ecrireLigne(0, place1_occupee ? "P1:OCC P2:OCC" : "P1:LIB P2:OCC");
    // Remplacer la ligne 1 selon l'état de P2 pour garder un libellé compact.
    if (!place1_occupee && !place2_occupee) ecrireLigne(0, "P1:LIB P2:LIB");
    else if (place1_occupee && !place2_occupee) ecrireLigne(0, "P1:OCC P2:LIB");
    char ligne2[17];
    snprintf(ligne2, sizeof(ligne2), "P3:%s LIBRE:%d", place3_occupee ? "OCC" : "LIB", places_libres);
    ecrireLigne(1, ligne2);
  }
}

void gererEntree() {
  unsigned long maintenant = millis();
  bool detectee = entreeActive();
  if (!detectee) entreeArmee = true;

  if (etatBarriere == FERMEE) {
    if (detectee && entreeArmee) {
      entreeArmee = false;
      if (places_libres > 0) {
        barriere.write(ANGLE_OUVERT);
        etatBarriere = OUVERTE;
        ouvertureDepuis = maintenant;
        entreeLibreChronometree = false;
      }
      // Si complet, la barrière reste fermée. L'écran complet est géré par afficher().
    }
    return;
  }

  if (!detectee) {
    if (!entreeLibreChronometree) {
      entreeLibreDepuis = maintenant;
      entreeLibreChronometree = true;
    }
  } else {
    entreeLibreChronometree = false;
  }
  bool vehiculeParti = entreeLibreChronometree &&
      (maintenant - entreeLibreDepuis >= DELAI_FERMETURE_MS);
  bool tempsMax = maintenant - ouvertureDepuis >= OUVERTURE_MAX_MS;
  if (vehiculeParti || tempsMax) {
    barriere.write(ANGLE_FERME);
    etatBarriere = FERMEE;
    entreeLibreChronometree = false;
    // Réarmement seulement après un état inactif; un capteur bloqué ne rouvre pas.
    entreeArmee = !detectee;
  }
}

void setup() {
  for (byte i = 0; i < 3; i++) {
    pinMode(TRIG[i], OUTPUT);
    pinMode(ECHO[i], INPUT);
    digitalWrite(TRIG[i], LOW);
  }
  pinMode(PIN_IR, INPUT);
  pinMode(PIN_LED, OUTPUT);
  digitalWrite(PIN_LED, LOW);
  barriere.attach(PIN_SERVO);
  barriere.write(ANGLE_FERME);
  lcd.init();
  lcd.backlight();
  ecrireLigne(0, "Initialisation");
  ecrireLigne(1, "Places: attente");
  dernierAffichage = millis() - INTERVALLE_LCD_MS;
}

void loop() {
  lirePlaces();
  digitalWrite(PIN_LED, places_libres > 0 ? HIGH : LOW);
  gererEntree();
  afficher();
}
