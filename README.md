# VTC Manager

[![CI](https://github.com/njaber/vtc-app/actions/workflows/ci.yml/badge.svg)](https://github.com/njaber/vtc-app/actions/workflows/ci.yml)

Application de gestion de réservations VTC : back-office (clients, chauffeurs, courses, factures et paiements), réservation en ligne pour les clients, espace chauffeur, notifications par e-mail.

Symfony 7.4 LTS · PHP 8.4 · Doctrine ORM 3 · PostgreSQL 16 · Twig · Turbo/Stimulus (AssetMapper, sans build Node).

## Fonctionnalités

- **Courses** : réservation avec estimation du prix en direct, affectation d'un chauffeur, démarrage, clôture, annulation. Les transitions invalides sont refusées.
- **Tarification** : prise en charge + prix au kilomètre avec minimum de course, forfait aéroport. Tous les tarifs sont configurables dans `.env`.
- **Disponibilité** : un chauffeur ne peut pas recevoir deux courses à moins de 90 minutes d'intervalle.
- **Facturation** : la facture est émise automatiquement à la clôture d'une course. Numérotation annuelle `F-AAAA-NNNNN`, ventilation HT / TVA / TTC, données client figées, mentions légales du vendeur, PDF téléchargeable et joint à l'e-mail.
- **Clients et chauffeurs** : fiches, recherche, historique des courses, désactivation d'un chauffeur.
- **Tableau de bord** : courses à affecter, en cours, chiffre d'affaires du mois.
- **Paiements** : encaissements partiels ou complets (carte, espèces, virement), refus des trop-perçus, factures à régler, encaissé du mois et reste à encaisser.
- **Réservation en ligne** : création de compte client, réservation avec estimation du prix, suivi des courses et des factures, annulation gratuite jusqu'à une heure avant la prise en charge.
- **Espace chauffeur** : le chauffeur voit ses courses, démarre et termine les siennes uniquement (voters).
- **Comptes** : confirmation de l'adresse e-mail avant la première réservation, mot de passe oublié. Liens signés (HMAC) à durée limitée et à usage unique, sans table de jetons.
- **E-mails** : confirmation de réservation, chauffeur affecté (client et chauffeur), annulation, facture. Envoi asynchrone via Messenger.
- **Sécurité** : trois profils (`ROLE_ADMIN` sur `/admin`, `ROLE_DRIVER` sur `/chauffeur`, `ROLE_CUSTOMER` sur `/mon-compte`), droits par course et par facture, protection CSRF sur toutes les actions, limitation des tentatives de connexion et des demandes de réinitialisation.

## Installation

```bash
composer install
docker compose up -d database mailer
bin/console doctrine:migrations:migrate -n
bin/console app:demo:load
symfony server:start -d
bin/console messenger:consume async   # envoie les e-mails en file d'attente
```

| Profil | E-mail | Mot de passe |
| --- | --- | --- |
| Administrateur | admin@vtc.local | admin1234 |
| Chauffeur | nicolas.robert@example.com | chauffeur1234 |
| Client | claire.martin@example.com | client1234 |

Les e-mails sont visibles dans Mailpit : http://127.0.0.1:8025.

Pour créer un compte administrateur : `bin/console app:user:create vous@exemple.fr`. Les accès chauffeur et client se créent depuis leur fiche dans le back-office ; un client peut aussi s'inscrire sur `/inscription`.

## Tests

```bash
bin/console doctrine:database:create --env=test
bin/console doctrine:migrations:migrate --env=test -n
bin/phpunit
```

La CI GitHub Actions rejoue ces étapes (plus `composer validate`, les lints du conteneur, du YAML et de Twig, et `doctrine:schema:validate`) sur PostgreSQL 16 à chaque push sur `main` et à chaque pull request.

## Déploiement avec Docker

Image multi-étapes : PHP 8.4-FPM (Alpine, OPcache avec préchargement, assets compilés) et nginx qui sert `public/`. `compose.prod.yaml` lance PostgreSQL, PHP-FPM, nginx et le worker Messenger.

```bash
cp .env.docker.dist .env.docker            # renseigner APP_SECRET, POSTGRES_PASSWORD, MAILER_DSN…
docker compose -f compose.prod.yaml --env-file .env.docker up -d --build
docker compose -f compose.prod.yaml --env-file .env.docker exec php bin/console doctrine:migrations:migrate -n
docker compose -f compose.prod.yaml --env-file .env.docker exec php bin/console app:user:create vous@exemple.fr
```

Les mentions légales des factures se règlent avec les variables `APP_COMPANY_*`.

## Architecture

```
src/
├── Shared/      Money : montant en centimes, immuable
├── Pricing/     Strategy (PricingPolicy taggées + PricingResolver) et décorateur de journalisation
├── Entity/        Customer, Driver, Ride (+ RideStatus), Invoice, Payment, User
├── Booking/       RideBooker, RideWorkflow, événements RideBooked/Assigned/Cancelled/Completed
├── Billing/       InvoiceIssuer, numérotation, PaymentRecorder, InvoicePdf (Dompdf), événement InvoiceIssued
├── Notification/  événements → messages Messenger → e-mails (Mailer + Twig)
├── Security/      AccountProvisioner, inscription, liens signés, voters RideVoter / InvoiceVoter
├── Form/          Formulaires ; réservation, inscription et paiement passent par des DTO
├── Controller/    Admin/ (back-office), Account/ (client), DriverArea/ (chauffeur), pages publiques
└── Command/       app:user:create, app:demo:load
```

- **Les règles métier vivent dans le domaine.** `Ride` refuse lui-même les transitions invalides, et `Invoice` refuse une course non terminée.
- **La facturation est découplée de la réservation.** `RideWorkflow` publie `RideCompleted` sans rien savoir de la facturation. La clôture et l'émission de la facture se font dans la même transaction.
- **Les e-mails ne ralentissent pas les pages.** Les événements métier mettent un message en file (transport Doctrine, dans la même transaction), un worker l'envoie ensuite.
- **Une facture se protège elle-même.** `Invoice::recordPayment()` refuse un montant nul ou supérieur au reste à payer.
- **Les nouveaux tarifs s'ajoutent sans modifier le reste.** Une nouvelle classe qui implémente `PricingPolicy` est découverte automatiquement par le conteneur.
- **L'horloge est injectée** (`ClockInterface`) : les dates sont testables.
- **Les liens de compte n'ont pas besoin de table.** La signature porte sur le hash du mot de passe (réinitialisation) ou sur la date de vérification : dès que la valeur change, le lien devient invalide.
