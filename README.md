# 01Fidélité

Carte de fidélité digitale à tampons pour les commerces (café, coiffeur, pâtisserie…), sans application pour le client.
Une solution 01Consulting — administrée depuis l'admin central (`/var/www/html/admin01`).

## Fonctionnement
- Le commerçant pose l'**affiche QR** (Espace › Affiche QR code). Le client scanne, saisit son prénom (et son WhatsApp, facultatif) : sa carte est créée et mémorisée sur son téléphone (cookie + adresse secrète `/c/{commerce}/k/{jeton}`).
- **Tampon**, au choix du commerçant (Ma carte de fidélité › Comment tamponner) :
  - **code commerçant** : le commerçant tape son code à 4 chiffres sur le téléphone du client (5 essais, puis blocage 15 min) ;
  - **scan** : le commerçant scanne le QR de la carte (`/s/{jeton}`) avec son téléphone connecté à son espace.
- Délai minimum entre deux tampons (3 h par défaut), premier tampon offert (option), carte pleine → cadeau remis → carte remise à zéro.
- Langues de la carte : français, arabe, anglais. Retrouver sa carte sur un nouveau téléphone : prénom + numéro.

## Formules (`config/fidelite.php`, modifiables dans l'admin central)
| | Gratuit | Essentiel | Pro |
|---|---|---|---|
| Clients | 30 | 300 | illimité |
| Anglais, statistiques, avis Google / réseaux | – | ✓ | ✓ |
| Notifications aux clients | – | ✓ | ✓ |
| Thèmes de la page client | Classique, Minimal | + Nuit, Kraft | les 7 |
| Carte à points selon le montant (bons d'achat) | ✓ | ✓ | ✓ |
| Parrainage entre clients | – | ✓ | ✓ |
| Clients à relancer sur WhatsApp | – | – | ✓ |
| Mention « 01Fidélité » | ✓ | – | – |

Essai : formule Pro pendant `trial_days`. **À l'échéance, le commerce repasse en Gratuit** (`fallback_plan`) : les cartes restent valables.

## Tampons
- Nombre de tampons pour le cadeau : 3 à 20 (*Ma carte de fidélité*), le dernier est le cadeau.
- Image des tampons obtenus : 13 choix (`config/fidelite.php` → `stamp_icons`), dont le logo du commerce. À l'inscription, l'image est choisie selon l'activité (café → tasse, coiffeur → ciseaux…).

## Carte à points (montant dépensé)
Au choix du commerçant dans *Ma carte de fidélité* (`shops.program` = `stamps` | `points`), pour une pharmacie, une supérette, une parfumerie…
- Réglages : tranche en DA (`point_step`), points par tranche (`point_value`), points pour le cadeau (`points_required`), points offerts en bienvenue et parrainage (`bonus_points`).
  Exemple « 500 DA offerts tous les 20 000 DA » : 100 DA = 1 point, 200 points, cadeau « Bon d'achat de 500 DA ».
- À la caisse, le commerçant saisit le **montant de l'achat** : puis son code sur le téléphone du client, ou après le scan de la carte, ou dans *Clients* (« + Achat »).
  Seules les tranches entières comptent (`Shop::pointsFor`) ; montant et points sont gardés dans `stamp_events` (`amount`, `points`), le total dans `customers.total_spent`.
- Le solde (`customers.points`) peut dépasser le seuil : à la remise du cadeau, le seuil est retiré et le **surplus est conservé**. On peut enregistrer un achat même quand le cadeau est prêt.
- Rappel « presque » quand il reste moins de 10 % des points ; variable `{reste_da}` dans les textes des rappels. Parrainage : le parrain gagne `bonus_points` au premier achat de l'ami.
- Les soldes tampons et points sont séparés : changer de type ne mélange rien.

## Parrainage
- Sur sa carte, le client a un lien d'invitation (`/c/{commerce}?ref={code}`) à envoyer sur WhatsApp ou à partager.
- L'ami qui crée sa carte avec ce lien est rattaché au client (`customers.referred_by`).
- **Le parrain gagne 1 tampon quand l'ami reçoit son premier vrai tampon** (code, scan ou ajout manuel) : il faut donc que l'ami vienne au commerce. Le tampon de bienvenue ne compte pas. Une seule fois par ami (`referral_rewarded_at`), sans dépasser le nombre de tampons du cadeau ; le parrain reçoit une notification si elles sont actives.
- Le code du lien (`ref_code`) est public et différent du jeton secret de la carte.
- Le commerçant l'active ou le coupe dans *Ma carte de fidélité* (`shops.referral`, actif par défaut) ; option `referral` des formules.
- Suivi : « invité par… » et « N amis invités » dans *Clients*, filleuls des 30 derniers jours sur l'accueil.

## Thèmes de la page client
7 thèmes : Classique, Minimal, Nuit, Kraft, Pop, Élégant, Aurore. La couleur du commerce sert d'accent dans chacun.
- Liste, descriptions et polices : `config/fidelite.php` → `themes` ; styles : `resources/css/card-themes.css` (`body.t-<clé>`).
- Choix dans *Ma carte de fidélité*. « Aperçu » ajoute `?theme=` à la page client : seul le commerçant connecté le voit.
- Un thème retiré de la formule retombe sur Classique.

## Notifications sur le téléphone des clients (Web Push)
- Sur sa carte, le client touche « Activer les notifications » (sur iPhone : après avoir ajouté la carte à l'écran d'accueil, iOS 16.4+).
- Espace › **Notifications** : message à tous les clients (1 par jour), ou à un client (« Notifier » dans la liste, 🔔 = abonné) ; historique.
- **Rappels automatiques** (chaque jour vers 11 h, dans la langue du client, un seul entre deux visites) : cadeau prêt non récupéré (après 3 j),
  plus qu'un tampon (après 2 j), client absent (après `absent_days`). Désactivables par le commerçant.
- **Textes des rappels modifiables** par le commerçant, dans chaque langue de sa carte (`shops.push_texts`), avec les variables
  `{prénom}`, `{tampons}`, `{total}`, `{cadeau}`, `{commerce}`. Champ vide = texte par défaut (`lang/*/card.php`, `auto_*`).
- Gratuit, sans fournisseur : clés VAPID générées par `php artisan fidelite:vapid` (dans `.env`). Ne pas les changer ensuite : les abonnements existants seraient perdus.
- Commande : `php artisan fidelite:push-auto` (planifiée ; repli automatique à la première visite après 11 h).
- Serveur sans IPv6 fonctionnel : `PUSH_FORCE_IPV4=true`. Production : HTTPS obligatoire.

## Cartes Apple Wallet / Google Wallet et alerte de proximité

**En pause** : désactivé tant que `FIDELITE_WALLET=true` n'est pas dans `.env`. En attendant, la carte client propose
de l'installer sur l'écran d'accueil (bouton « Installer ma carte » sur Android, 3 gestes guidés sur iPhone).
À la réactivation, faire Apple et Google ensemble.

Option de formule `wallet` (Essentiel et Pro par défaut). Le client ajoute sa carte dans son Wallet depuis sa carte en ligne.
Les tampons s'y mettent à jour seuls, les messages du commerce (message à tous, relance, rappels automatiques) y arrivent en
notification, et le téléphone rappelle la carte quand le client passe près du commerce (position réglée dans
Paramètres › Carte Wallet, bouton « Je suis dans mon commerce »). Chaque service est actif dès que ses accès sont dans `.env`.
Les fichiers de clés vont dans `storage/app/private/wallet/` (ignoré par git).

### Google Wallet (gratuit)
1. Google Cloud Console : créer un projet, activer l'API **Google Wallet API**, créer un **compte de service** et une **clé JSON**
   → `storage/app/private/wallet/google-service-account.json`.
2. [Google Pay & Wallet Console](https://pay.google.com/business/console) : créer le compte émetteur (Issuer ID), puis dans
   « Utilisateurs », inviter l'e-mail du compte de service avec le rôle **Développeur**.
3. `.env` : `GOOGLE_WALLET_ISSUER_ID=...` (et `GOOGLE_WALLET_PREFIX=fid` en production, `fidtest` en local).
4. En mode démo, seuls les comptes Google ajoutés comme testeurs peuvent enregistrer une carte : demander l'accès
   « Publishing » dans la console pour l'ouvrir à tous. Les images (logo, tampons) doivent être accessibles en HTTPS.

### Apple Wallet (Apple Developer Program, 99 $/an)
1. developer.apple.com › Identifiers › **Pass Type IDs** : créer `pass.<domaine>.fidelite`.
2. Sur le serveur : `openssl req -new -newkey rsa:2048 -nodes -keyout apple-pass.key -out apple-pass.csr -subj "/CN=01Fidelite"`,
   puis « Create Certificate » sur le Pass Type ID avec ce CSR, télécharger `pass.cer`.
3. `openssl x509 -inform der -in pass.cer -out cert.pem && cat cert.pem apple-pass.key > storage/app/private/wallet/apple-pass.pem`
4. Certificat intermédiaire : télécharger [AppleWWDRCAG4.cer](https://www.apple.com/certificateauthority/AppleWWDRCAG4.cer),
   `openssl x509 -inform der -in AppleWWDRCAG4.cer -out storage/app/private/wallet/AppleWWDRCAG4.pem`.
5. `.env` : `APPLE_PASS_TYPE_ID=pass.<domaine>.fidelite`, `APPLE_TEAM_ID=<Team ID>`,
   `APPLE_PASS_CERT=/chemin/storage/app/private/wallet/apple-pass.pem`.
6. Le site doit être en HTTPS : les iPhone appellent `https://<site>/api/wallet/apple/v1/...` pour les mises à jour.

## Installation
```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate   # renseigner DB_*, ADMIN_API_TOKEN
php artisan migrate --seed && php artisan storage:link && php artisan fidelite:vapid
php artisan serve --port=8001
```
Rappels d'échéance : `php artisan fidelite:remind-expiring` (planifié à 9 h ; repli automatique à la première visite du jour).

## API d'administration
`/api/admin/*` (jeton `ADMIN_API_TOKEN`), utilisée par l'admin central : comptes, prolongation, mot de passe,
connexion à l'espace du client (lien signé `/sso/{user}` à usage unique), réglages, rappels.
