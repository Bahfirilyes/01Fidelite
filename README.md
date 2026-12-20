# 01Fidélité

Carte de fidélité digitale à tampons pour les commerces (café, coiffeur, pâtisserie…), sans application pour le client.
Une solution 01Solutions — administrée depuis l'admin central (`/var/www/html/admin01`).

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
| Clients à relancer sur WhatsApp | – | – | ✓ |
| Mention « 01Fidélité » | ✓ | – | – |

Essai : formule Pro pendant `trial_days`. **À l'échéance, le commerce repasse en Gratuit** (`fallback_plan`) : les cartes restent valables.

## Tampons
- Nombre de tampons pour le cadeau : 3 à 20 (*Ma carte de fidélité*), le dernier est le cadeau.
- Image des tampons obtenus : 13 choix (`config/fidelite.php` → `stamp_icons`), dont le logo du commerce. À l'inscription, l'image est choisie selon l'activité (café → tasse, coiffeur → ciseaux…).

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
