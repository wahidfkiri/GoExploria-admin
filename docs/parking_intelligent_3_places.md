# Parking intelligent à 3 places — Arduino Uno R3 et mBlock 5

Ce guide répond au prompt fourni. Il distingue les blocs de logique ordinaires des extensions matérielles : mBlock 5 documente la sélection et la programmation de cartes Arduino ainsi que la création d’extensions Arduino, mais cela ne garantit pas qu’une extension prête à l’emploi pour les HC‑SR04 standard et le LCD I2C soit installée. Makeblock documente un bloc ultrason pour son module Me, à port unique, qui n’est pas le HC‑SR04 à broches TRIG/ECHO décrit ici. Pour avoir un résultat reproductible maintenant, le programme C++ ci-dessous est la référence. Pour rester en blocs, il faut des extensions Arduino compatibles pour chaque périphérique (ou créer les blocs indiqués avec Extension Builder).

## 1. Compatibilité et précautions

- L’affectation D2 à D10 est compatible avec l’Uno R3 : ces broches sont utilisées comme E/S numériques. D9 n’a pas besoin d’être une broche PWM pour le servo avec la bibliothèque `Servo`.
- Sur Uno R3, I2C utilise SDA=A4 et SCL=A5 (les broches SDA/SCL dédiées, si présentes, sont reliées au même bus).
- Le LCD I2C exige une bibliothèque et une adresse vérifiée. Le code ci-dessous utilise l’API courante de `LiquidCrystal_I2C` (`init`, `backlight`, `setCursor`, `print`), souvent disponible sous l’adresse `0x27`; certains modules sont en `0x3F`. Faire un scan I2C ou vérifier le marquage/guide du module avant de conclure à une panne.
- Dans mBlock 5, ajouter l’appareil Arduino Uno, choisir le mode Upload, connecter la carte en USB et téléverser. Selon la version, la carte apparaît dans la bibliothèque ou doit être ajoutée comme appareil Arduino. Makeblock documente la création d’appareils/extensions Arduino et leur transcodage C; une extension `.mext` peut être importée dans le client.
- Les blocs logiques standard (variables, conditions, opérateurs, boucle, broches numériques) ne remplacent pas les fonctions `pulseIn`, I2C et Servo. Ne chercher les blocs « HC-SR04 » ou « LCD I2C » que si l’extension correspondant précisément au matériel est installée. Il n’existe pas de nom de bloc universel garanti par le seul prompt. Une extension LCD doit exposer init/adresse, curseur et texte; une extension HC-SR04 doit exposer une mesure avec TRIG et ECHO distincts; une extension Servo doit exposer attach/angle. Vérifier les transcodages C de chaque extension avant téléversement.
- Si la version de mBlock ne permet pas d’importer/créer ces extensions, utiliser Arduino IDE avec le même programme C++ ci-dessous. Ne pas coller arbitrairement du C++ dans un bloc Scratch.

## 2. Câblage

Éteindre/débrancher l’Uno pendant le câblage. Toutes les masses doivent être communes.

| Élément | Connexions Uno |
|---|---|
| HC-SR04 place 1 | VCC→5V, GND→GND, TRIG→D2, ECHO→D3 |
| HC-SR04 place 2 | VCC→5V, GND→GND, TRIG→D4, ECHO→D5 |
| HC-SR04 place 3 | VCC→5V, GND→GND, TRIG→D6, ECHO→D7 |
| FC-51 entrée | VCC→5V, GND→GND, OUT→D8 |
| SG90 | signal (souvent orange/jaune)→D9; alimentation et masse selon la section alimentation ci-dessous |
| LED globale | D10→résistance 220 Ω→anode LED; cathode→GND |
| LCD I2C | VCC→5V, GND→GND, SDA→A4, SCL→A5 |

La longue patte de la LED est généralement l’anode (+); la patte courte et le méplat du boîtier indiquent généralement la cathode (−). Si les pattes sont coupées, vérifier la fiche de la LED. La résistance de 220 Ω est en série; son sens n’a pas d’importance. Une seule LED est câblée, les trois autres restent inutilisées.

**Alimentation du servo :** le SG90 peut provoquer des appels de courant et des baisses de tension; ne pas présumer que la sortie 5V de l’Uno peut l’alimenter sans souci, surtout avec le LCD et les capteurs. Le montage reçu ne comprend pas d’alimentation externe. Si le servo fait redémarrer la carte, tremble ou force, ajouter une alimentation régulée 5 V suffisamment dimensionnée pour le servo. Relier le GND de cette alimentation au GND de l’Uno et au GND du servo. Alimenter le fil rouge du servo depuis le +5 V externe, son GND depuis le 0 V externe, et garder uniquement le fil signal sur D9. Ne jamais relier simultanément le +5 V externe au 5V de l’Uno sans schéma d’alimentation prévu pour cela; respecter la polarité et ne jamais appliquer plus que la tension autorisée par le servo.

## 3. Réglages et stratégie

Dans le code, commencer avec `SEUIL_OCCUPATION_CM = 20`; mesurer la distance capteur-sol/place vide et capteur-voiture/place occupée, puis placer le seuil entre les deux valeurs observées. Le seuil dépend de la hauteur, de l’orientation et de la maquette.

Les capteurs sont déclenchés un par un, avec 60 ms entre mesures. Une absence d’écho au démarrage est traitée comme « occupée » par prudence; une place initialement considérée occupée ne devient libre qu’après deux mesures valides successives à au moins le seuil. Une lecture isolée ne bascule donc pas l’état.

La LED est exclusivement globale : `places_libres > 0` donne HIGH, sinon LOW. Le FC-51 est actif LOW par défaut dans le code; présenter une main devant le capteur et vérifier la sortie pour confirmer. Inverser `FC_ACTIF_BAS` si nécessaire. Régler sa portée avec le potentiomètre, sans le placer face à une source IR parasite.

Le servo a des angles fermés/ouvert définis par `ANGLE_FERME` et `ANGLE_OUVERT`, à calibrer mécaniquement. Le FC-51 ne prouve pas qu’une voiture entière a franchi la barrière. Le code ouvre à la détection si une place est libre, puis referme après disparition du signal pendant 500 ms; un maximum de 10 s évite une ouverture infinie si le capteur reste actif. Ce maximum est une limite de sécurité, pas une confirmation de passage; ajuster la géométrie et le délai à la maquette et garder les doigts hors de la barrière.

## 4. Variables à créer dans mBlock

`distance_P1`, `distance_P2`, `distance_P3`; `place1_occupee`, `place2_occupee`, `place3_occupee`; `places_libres`; `SEUIL_OCCUPATION_CM`; `FC_ACTIF_BAS`; `ANGLE_FERME`; `ANGLE_OUVERT`; `etatBarriere`; compteurs de stabilité et horodatages. Les extensions peuvent avoir leurs propres noms de blocs, mais doivent remplir ces variables sans changer les règles ci-dessus.

## 5. Assemblage en blocs (structure fidèle, extensions nécessaires)

Les libellés entre guillemets ci-dessous décrivent les blocs de logique standard ou les fonctions que l’extension devra réellement fournir; ils ne prétendent pas qu’un bloc périphérique nommé ainsi est préinstallé.

1. **Événements / initialisation** : bloc de démarrage Uno; fixer D10 en sortie, D8 en entrée, initialiser HC-SR04 1/2/3 avec les paires TRIG/ECHO; initialiser LCD I2C à l’adresse détectée (16×2) et activer rétroéclairage; attacher le servo D9 et l’envoyer à `ANGLE_FERME`. Les étapes de capteurs/LCD/servo requièrent les extensions correspondantes.
2. **Boucle principale** : bloc `répéter indéfiniment`.
3. **Mesures** : appeler successivement la mesure HC-SR04 (D2/D3), stocker dans `distance_P1`, attendre 0,06 s; répéter pour D4/D5 et D6/D7. Si l’extension ne rend pas de valeur invalide distincte en cas d’absence d’écho, elle ne permet pas la stratégie sûre du code; choisir le C++.
4. **États** : comparer chaque distance au seuil. Ne confirmer une transition qu’après deux mesures cohérentes; une mesure invalide maintient/force l’état occupé selon la politique de sécurité retenue.
5. **Disponibilité** : remettre `places_libres` à 0; ajouter 1 pour chaque état libre.
6. **LED** (blocs Broches / contrôle / opérateurs) : `si places_libres > 0` alors écrire D10 HIGH, sinon écrire D10 LOW.
7. **LCD** : écrire deux lignes limitées à 16 caractères, sans effacer l’écran à chaque tour. Si zéro libre, alterner périodiquement `PARKING COMPLET` et la ligne des trois états; la ligne normale est `P1:LIB P2:OCC` puis `P3:LIB LIBRE:2` (chaque ligne ≤16 caractères). Ces blocs sont ceux de l’extension LCD, à vérifier dans son interface.
8. **Entrée/barrière** : lire D8; comparer au niveau actif configuré. Si détection nouvelle et au moins une place libre, écrire angle ouvert et enregistrer l’heure. Quand le FC-51 n’est plus actif depuis 500 ms, refermer. Si le délai d’ouverture dépasse 10 s, refermer également. Si complet, rester fermé et afficher l’écran complet. Cette logique temporisée est préférable à un long bloc « attendre » qui gèle la mise à jour des capteurs.

Pour obtenir ces blocs dans mBlock, l’approche vérifiable est de créer/importer une extension Arduino via Extension Builder et d’examiner les transcodages C (Makeblock documente ce mécanisme). La bibliothèque Servo Arduino est standard côté Arduino, mais sa présence ne garantit pas un bloc servo prêt à l’emploi dans mBlock. Les deux versions ne seront réellement identiques que si les blocs transcodent vers le même comportement et les mêmes délais que le C++ ci-dessous.

## 6. Programme Arduino C++ complet

Bibliothèques : `Servo` (incluse avec le cœur Arduino AVR dans l’environnement Arduino courant) et `LiquidCrystal_I2C` (installer une version fournissant l’API `init()` ci-dessous). `Wire` est fournie avec le cœur Arduino. Dans Arduino IDE, sélectionner **Arduino Uno**, le port correspondant, installer la bibliothèque LCD puis téléverser. Vérifier l’adresse LCD, le niveau FC-51 et les angles avant le montage final.

```cpp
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
```

**Note sur le LCD :** la ligne normale est construite pour rester à 16 colonnes. L’adresse `0x27` et la méthode `init()` dépendent de la variante de bibliothèque; adapter à la bibliothèque réellement installée. Si la compilation échoue uniquement sur `init()`, consulter l’exemple de cette bibliothèque et employer son initialiseur (certaines variantes utilisent `begin(16, 2)`).

## 7. Procédure de test

Faire les tests d’abord sans mouvement mécanique du servo (bras désaccouplé ou zone dégagée), puis fixer la barrière après calibration. Attendre quelques cycles après chaque changement, car deux lectures cohérentes sont nécessaires.

| Test | Situation | Résultat attendu |
|---|---|---|
| 1 | 3 places dégagées et correctement mesurées | LCD LIBRE:3, LED allumée |
| 2 | Place 1 occupée, places 2 et 3 libres | LCD LIBRE:2, LED allumée |
| 3 | Deux places occupées | LCD LIBRE:1, LED allumée |
| 4 | Trois places occupées | LCD alterne état et PARKING COMPLET, LIBRE:0, LED éteinte |
| 5 | Voiture devant FC-51 avec au moins une place libre | Barrière s’ouvre puis se ferme après retrait + 500 ms |
| 6 | Voiture devant FC-51 avec parking complet | Barrière reste fermée et écran complet visible |
| 7 | Retirer un obstacle d’une place | Nombre libre augmente; LED s’allume dès qu’il est supérieur à zéro |
| 8 | Aucun véhicule devant FC-51 | Barrière reste fermée |
| 9 | Aucun écho d’un capteur | Place concernée reste comptée occupée (mode prudent) |
| 10 | FC-51 maintenu actif | Barrière se referme au plus tard après 10 s; ce délai ne confirme pas le franchissement |

## 8. Dépannage rapide

- **LCD rétroéclairé, sans texte** : vérifier SDA/SCL, adresse I2C et contraste du potentiomètre bleu du backpack.
- **Mesures instables ou places toutes occupées** : vérifier TRIG/ECHO, GND commun, orientation, alimentation et absence d’obstacles proches; mesurer les distances réelles et régler le seuil. Les trois modules ne doivent pas être déclenchés simultanément.
- **FC-51 inversé** : tester son OUT, puis basculer `FC_ACTIF_BAS`; régler le potentiomètre de portée.
- **Servo qui tremble ou Uno qui redémarre** : alimentation 5 V externe adéquate pour le servo, masses communes, bras non coincé et angles réduits/calibrés.
- **Téléversement mBlock impossible** : confirmer Uno sélectionnée, câble USB de données, bon port, mode Upload, pilote/connexion disponible et aucune autre application utilisant le port série.
- **Compilation LCD** : conflit fréquent de bibliothèques portant le même nom; installer une seule bibliothèque compatible et vérifier adresse/constructeur dans ses exemples.

## Références de compatibilité

- [Programmer un appareil avec mBlock 5 (Makeblock)](https://support.makeblock.com/hc/en-us/articles/4410698060695-Program-a-Device-on-mBlock-5)
- [Créer un appareil Arduino et téléverser une extension mBlock (Makeblock)](https://support.makeblock.com/hc/en-us/articles/15237477323543-Example-Arduino-Device-Add-an-Arduino-Device)
- [Capteur ultrason Me et ses blocs (Makeblock)](https://support.makeblock.com/hc/en-us/articles/12797662557719-About-Me-Ultrasonic-Sensor-for-mBot) — module Makeblock spécifique, distinct du HC-SR04 à TRIG/ECHO.
- [Vue d’ensemble Arduino Uno R3 (Arduino)](https://support.arduino.cc/hc/en-us/articles/7901453165724-An-overview-of-different-UNO-boards)
- [Commande d’un servo (Arduino)](https://docs.arduino.cc/tutorials/generic/basic-servo-control)
