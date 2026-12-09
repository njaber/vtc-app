# VTC Manager

Back-office de gestion de réservations VTC : clients, chauffeurs, courses et factures.

Symfony 7.4 LTS · PHP 8.4 · Doctrine ORM 3 · PostgreSQL 16 · Twig · Turbo/Stimulus (AssetMapper, sans build Node).

## Fonctionnalités

- **Courses** : réservation avec estimation du prix en direct, affectation d'un chauffeur, démarrage, clôture, annulation. Les transitions invalides sont refusées.
- **Tarification** : prise en charge + prix au kilomètre avec minimum de course, forfait aéroport. Tous les tarifs sont configurables dans `.env`.
- **Disponibilité** : un chauffeur ne peut pas recevoir deux courses à moins de 90 minutes d'intervalle.
- **Facturation** : la facture est émise automatiquement à la clôture d'une course. Numérotation annuelle `F-AAAA-NNNNN`, ventilation HT / TVA / TTC, données client figées, version imprimable.
- **Clients et chauffeurs** : fiches, recherche, historique des courses, désactivation d'un chauffeur.
- **Tableau de bord** : courses à affecter, en cours, chiffre d'affaires du mois.
- **Sécurité** : connexion par formulaire, back-office réservé à `ROLE_ADMIN`, protection CSRF sur toutes les actions.

## Installation

```bash
composer install
docker compose up -d database
bin/console doctrine:migrations:migrate -n
bin/console app:demo:load          # données de démo + compte admin@vtc.local / admin1234
symfony server:start -d
```

Pour créer un vrai compte : `bin/console app:user:create vous@exemple.fr`.

## Tests

```bash
bin/console doctrine:database:create --env=test
bin/console doctrine:migrations:migrate --env=test -n
bin/phpunit
```

## Architecture

```
src/
├── Shared/      Money : montant en centimes, immuable
├── Pricing/     Strategy (PricingPolicy taggées + PricingResolver) et décorateur de journalisation
├── Entity/      Customer, Driver, Ride (+ RideStatus), Invoice, User
├── Booking/     RideBooker (réservation), RideWorkflow (transitions), événement RideCompleted
├── Billing/     InvoiceIssuer, numérotation, écouteur RideCompleted → facture
├── Form/        Formulaires ; la réservation passe par un DTO (RideBooking)
├── Controller/  Contrôleurs fins : ils délèguent aux services Booking/Billing
└── Command/     app:user:create, app:demo:load
```

- **Les règles métier vivent dans le domaine.** `Ride` refuse lui-même les transitions invalides, et `Invoice` refuse une course non terminée.
- **La facturation est découplée de la réservation.** `RideWorkflow` publie `RideCompleted` sans rien savoir de la facturation. La clôture et l'émission de la facture se font dans la même transaction.
- **Les nouveaux tarifs s'ajoutent sans modifier le reste.** Une nouvelle classe qui implémente `PricingPolicy` est découverte automatiquement par le conteneur.
- **L'horloge est injectée** (`ClockInterface`) : les dates sont testables.
