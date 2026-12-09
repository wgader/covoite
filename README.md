# Covoite

Application de covoiturage (projet BUT MMI 3e année, Université de Limoges) — Symfony 8.1, PHP 8.5, MySQL 8, le tout dans Docker (FrankenPHP).

Fonctionnalités : recherche de trajets autour d'un lieu (rayon en km), publication d'un trajet en plusieurs étapes avec autocomplétion des adresses, gares et magasins, carte de l'itinéraire, réservations (demande, acceptation, annulation), messagerie en temps réel, notifications (dans l'app et par e-mail), avis avec étoiles, profil avec photo, mot de passe oublié, suppression de compte, back-office d'administration.

## Prérequis

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (Docker Compose v2.10 ou plus récent)
- Les ports **80**, **443**, **8025** (e-mails) et **8080** (phpMyAdmin) libres

Rien d'autre à installer : PHP, Composer et MySQL tournent dans les conteneurs.

## Lancer le projet

```bash
git clone https://github.com/wgader/covoite.git
cd covoite

docker compose build --pull
docker compose up -d --wait
```

Le premier démarrage prend quelques minutes : le conteneur installe les dépendances (`composer install`), attend la base de données puis crée les tables (migrations).

Ensuite, charger les données de démonstration :

```bash
docker compose exec php bin/console doctrine:fixtures:load -n
```

Puis ouvrir **https://localhost** et accepter le certificat de sécurité local (« Paramètres avancés » puis « Continuer vers localhost »).

## Comptes de démonstration

Mot de passe pour tous les comptes : **`Covoite2026!`**

| Compte | Rôle |
|---|---|
| `admin@covoite.fr` | Administrateur (back-office sur https://localhost/admin) |
| `pierre@exemple.fr` | Conducteur (trajets Angoulême → Bordeaux, Soyaux → Poitiers…) |
| `sophie@exemple.fr` | Conductrice, a déjà fait un trajet et reçu un avis |
| `lucas@exemple.fr` | Conducteur (voiture électrique), a une demande en attente |
| `emma@exemple.fr` | Passagère, a une réservation acceptée |

Pour tester une réservation de bout en bout, ouvrir deux navigateurs (ou une fenêtre privée) avec deux comptes différents.

## Outils de développement

| Adresse | Rôle |
|---|---|
| https://localhost | L'application |
| http://localhost:8025 | **Mailpit** : tous les e-mails envoyés par l'app (notifications, mot de passe oublié) arrivent ici, aucun ne part vraiment |
| http://localhost:8080 | phpMyAdmin (utilisateur et mot de passe : ceux du fichier `.env`) |

Commandes utiles :

```bash
docker compose logs -f php                       # journaux de l'application
docker compose exec php bin/console              # liste des commandes Symfony
docker compose exec php bin/console app:close-past-trips   # termine les trajets passés
docker compose down                              # arrêter
```

## Configuration (facultatif)

L'application fonctionne sans aucune clé. Deux clés gratuites améliorent le rendu ; elles se mettent dans un fichier `.env.local` (jamais envoyé sur Git) :

```dotenv
# Fond de carte CARTO "Voyager" (sinon : fond gris clair Esri) — https://carto.com/basemaps/apikey/
CARTO_BASEMAPS_KEY=
# Autocomplétion des lieux par Geoapify (sinon : IGN pour les adresses + OpenStreetMap/Photon pour les gares et magasins)
GEOAPIFY_KEY=
```

Les valeurs du fichier `.env` (mots de passe de la base, secrets) sont des valeurs de **développement** uniquement.

## Organisation du code

```
src/
  Controller/        pages et actions : un contrôleur fin = droits + formulaire + réponse
    Admin/           back-office EasyAdmin (membres, trajets, avis, messages, journal de modération)
  Entity/            tables de la base (Doctrine)
  Repository/        toutes les requêtes à la base (aucune requête dans les contrôleurs)
  Form/              formulaires (FormType) et leurs règles de validation
  Service/           logique métier : TripManager, BookingManager, TripFinder, Moderation, notifications...
  Model/             TripSearch : critères de recherche lus dans l'URL et nettoyés
  Security/Voter/    qui a le droit de faire quoi sur quel objet (TripVoter, BookingVoter...)
  EventListener/     en-têtes de sécurité, déconnexion d'un compte suspendu, clôture des trajets passés
  Validator/         règles de validation communes (TextRules)
templates/           pages Twig (Tailwind CSS)
assets/              JavaScript (autocomplétion des lieux, calendrier)
migrations/          évolutions de la base de données
```

Bonnes pratiques suivies : les données d'un formulaire sont toujours lues par un `FormType`
(`createForm()` + `handleRequest()` + `isSubmitted() && isValid()`), les liens sont toujours générés
par `path()` / `url()` / `asset()`, et les contrôles d'accès passent par `#[IsGranted]` et des Voters.

## Qualité du code

Analyse statique avec **PHPStan niveau 5** (extensions Symfony et Doctrine) : 0 erreur.

```bash
docker compose exec php composer phpstan
```

Autres vérifications :

```bash
docker compose exec php bin/console lint:container
docker compose exec php bin/console lint:twig templates
docker compose exec php bin/console doctrine:schema:validate
```

## Sécurité

- **Contrôle du propriétaire** sur chaque action (Voters + `#[IsGranted]`) : trajet, réservation, véhicule,
  message, notification, profil. Changer un identifiant dans l'URL renvoie « Accès refusé ».
- **Messagerie** : on ne peut écrire qu'à un membre avec qui on a un lien (conversation existante,
  trajet en commun, ou conducteur d'un trajet à venir), pas à n'importe qui en changeant l'id.
- **CSRF** : tous les formulaires et boutons d'action ont un jeton lié à la session, y compris la déconnexion.
- Validation de tous les champs côté serveur (longueurs, caractères autorisés, formats) ; les erreurs sont
  affichées sous le champ concerné.
- Limites anti-abus : connexion (5 essais / 15 min), inscription, messages, recherche de lieux, mot de passe.
- Mots de passe : 8 caractères minimum avec majuscule, chiffre et caractère spécial ; ceux qui apparaissent
  dans des fuites de données connues sont refusés.
- Lien de réinitialisation du mot de passe signé, valable 1 h et utilisable une seule fois.
- Photos de profil vérifiées et ré-encodées (données cachées supprimées).
- Compte suspendu par un administrateur : connexion refusée et session en cours fermée.
- En-têtes HTTP de sécurité (anti clickjacking, nosniff, Referrer-Policy) et cookie de session httponly / samesite.
- Modération : rien n'est effacé brutalement (suspension réversible ou suppression douce), chaque action
  d'un administrateur est tracée dans le journal de modération.

## Historique Git

Le dépôt a été créé à partir du modèle **Symfony Docker** (github.com/dunglas/symfony-docker). L'historique
de ce modèle (ses propres commits et contributeurs) a été remplacé par un seul commit de départ,
« chore: base du projet (modèle Symfony Docker / FrankenPHP) ». Tous les commits suivants sont ceux du
projet Covoite, avec leur date d'origine : aucun n'a été fusionné ni supprimé.

```bash
git log --format='%h %ad %s' --date=short
```

## Auteur

Wahel Gader — BUT MMI, IUT du Limousin.

L'environnement Docker est basé sur le modèle open source Symfony Docker (licence MIT, voir `LICENSE`).
