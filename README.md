# VTC Manager

[![CI](https://github.com/njaber/vtc-app/actions/workflows/ci.yml/badge.svg)](https://github.com/njaber/vtc-app/actions/workflows/ci.yml)

Application de gestion de réservations VTC : back-office (clients, chauffeurs, courses, factures et paiements), réservation en ligne pour les clients, espace chauffeur, notifications par e-mail.

Symfony 7.4 LTS · PHP 8.4 · Doctrine ORM 3 · PostgreSQL 16 · Twig · Turbo/Stimulus (AssetMapper, sans build Node).

## Fonctionnalités

- **Courses** : réservation avec estimation du prix en direct, affectation d'un chauffeur, démarrage, clôture, annulation. Le cycle de vie est une machine à états du composant Workflow : les transitions invalides sont refusées et les boutons affichés en dépendent.
- **Véhicules et gammes** : parc de véhicules (berline, berline affaires, van de 7 places) attribués aux chauffeurs. Le client choisit la gamme à la réservation ; seuls les chauffeurs dont le véhicule correspond sont proposés à l'affectation, et la course retient le véhicule utilisé.
- **Tarification** : prise en charge + prix au kilomètre avec minimum de course, forfait aéroport, majoration par gamme (+40 % affaires, +30 % van). Tous les tarifs sont configurables dans `.env`.
- **Majorations horaires** : nuit (21 h–6 h, +20 %), dimanche et jours fériés (+15 %, Pâques calculé), heures de pointe en semaine (7 h–9 h 30 et 17 h–19 h 30, +10 %). La plus forte s'applique, pas les forfaits aéroport ; taux dans `.env`. La majoration est affichée à l'estimation, figée sur la course et rappelée sur la facture.
- **Trajets réguliers** : le client programme un trajet récurrent (jours, heure, période) ; les courses sont réservées automatiquement 7 jours à l'avance (tâche de 5 h), sans e-mail de confirmation à chaque fois mais avec le rappel de la veille. Suspendre ou terminer une série annule ses courses à venir ; le back-office voit et gère toutes les séries.
- **Affectation suggérée** : pour une course à affecter, les chauffeurs disponibles de la bonne gamme sont classés (charge du jour, note moyenne, déjà dans la même ville après leur course précédente) avec leurs raisons ; affectation en un clic depuis la course ou directement dans le planning.
- **Rémunération des chauffeurs** : relevé mensuel `R-AAAA-NNNNN` émis le 1er du mois (courses terminées et frais d'annulation, chiffre d'affaires HT, commission de la plateforme de 20 %, part chauffeur, frais remboursés, pourboires, total à verser), envoyé en PDF au chauffeur, consultable dans son espace avec la part provisoire du mois en cours, exportable en CSV. Les courses dont la facture a été annulée sont exclues.
- **Disponibilité** : un chauffeur ne peut pas recevoir deux courses à moins de 90 minutes d'intervalle.
- **Indisponibilités des chauffeurs** : congés et absences déclarés par le chauffeur dans son espace ou par la régulation. Aucune course ne peut lui être affectée pendant ces périodes (ni suggérée), une période qui recouvre une course déjà affectée est refusée, et les absences apparaissent dans le planning.
- **Documents des chauffeurs** : permis, carte professionnelle VTC, visite médicale et assurance, avec date de fin de validité et justificatif (PDF, JPEG ou PNG, stocké hors du dossier public et servi après contrôle d'accès). Un chauffeur dont un document manque ou est expiré à la date de la course ne peut pas être affecté ; il est prévenu par e-mail 30 jours avant l'échéance (copie à la société) et voit l'état de ses documents dans son espace.
- **Arrêts et attente** : jusqu'à 3 arrêts intermédiaires par course (itinéraire calculé en passant par chaque arrêt, 8 € par arrêt). À la fin de la course, le chauffeur indique l'attente sur place : les 5 premières minutes sont offertes, la suite est facturée 0,50 € la minute sur une ligne à part de la facture. Tarifs dans `.env`.
- **Annulation tardive et client absent** : annuler moins de 24 heures avant la prise en charge coûte 50 % du prix (le client est prévenu avant de confirmer ; la régulation choisit d'appliquer ou non les frais). Quinze minutes après l'heure prévue, le chauffeur ou la régulation peut déclarer le client absent : 100 % du prix est facturé. Ces frais donnent une facture, entrent dans le relevé du chauffeur et apparaissent dans l'API (`cancellationFee`). Délais et pourcentages dans `.env`.
- **Frais annexes refacturés** : pendant ou après la course, le chauffeur déclare péages et stationnements avec la photo du ticket. La facture attend que la régulation ait validé ou refusé chaque frais (page « Frais à valider ») ; les frais validés y figurent en débours, hors TVA (compte 467 dans le journal des ventes), et sont remboursés au chauffeur sur son relevé.
- **Pourboires en ligne** : après une course terminée, le client peut laisser un pourboire (2, 5, 10 € ou montant libre) par Stripe Checkout. Le pourboire, enregistré par le même webhook signé, est reversé en totalité au chauffeur sur le relevé du mois où il est reçu.
- **Entretien des véhicules** : kilométrage relevé par le chauffeur ou la régulation, interventions planifiées à une date et/ou un kilométrage (révision, vidange, pneus, contrôle technique), échéance suivante planifiée automatiquement une fois l'intervention faite, alerte par e-mail 30 jours ou 1 000 km avant. Un véhicule immobilisé ou dont le contrôle technique est dépassé ne peut plus être affecté (ni suggéré), et les courses à réaffecter sont listées.
- **Devis** : la régulation chiffre un trajet pour un client ou un prospect ; le devis `D-AAAA-NNNNN` part par e-mail avec son PDF et un lien signé. Le destinataire l'accepte ou le refuse en ligne, sans compte : l'acceptation réserve la course au prix du devis (le client est créé s'il n'existe pas). Validité réglable, au plus tard 2 heures avant la prise en charge ; les devis sans réponse expirent automatiquement.
- **Facturation** : la facture est émise automatiquement à la clôture d'une course. Numérotation annuelle `F-AAAA-NNNNN`, ventilation HT / TVA / TTC, données client figées, mentions légales du vendeur, PDF téléchargeable et joint à l'e-mail.
- **Comptes entreprise** : un client rattaché à une entreprise n'est plus facturé course par course. Ses courses sont regroupées en une facture mensuelle (une ligne par course), émise le 1er du mois à l'adresse de facturation de l'entreprise, payable à 30 jours (délai réglable, 60 jours au plus). Bouton « Facturer maintenant » pour une facture anticipée. Les collaborateurs voient les factures de leur entreprise. Les relances partent de l'échéance.
- **Codes promo** : remise en pourcentage ou en euros, période de validité, nombre maximal d'utilisations. Le code se saisit à la réservation (site, back-office, API) ; l'estimation affiche le prix remisé. La remise est figée sur la course et apparaît sur la facture. Une annulation rend l'utilisation.
- **Notation** : le client note la course terminée (1 à 5 étoiles, commentaire), depuis son espace ou l'API ; un e-mail l'y invite le lendemain. Note moyenne sur les fiches et la liste des chauffeurs, dans l'espace chauffeur et les statistiques.
- **Suivi du chauffeur en direct** : pendant la course, le chauffeur partage sa position depuis son téléphone ; le client et la régulation suivent la voiture sur une carte (Leaflet, fond IGN) mise à jour par Mercure. La position est conservée en cache 15 minutes et oubliée à la fin de la course.
- **Clients et chauffeurs** : fiches, recherche, historique des courses, désactivation d'un chauffeur.
- **Tableau de bord** : courses à affecter, en cours, chiffre d'affaires du mois.
- **Planning** : grille hebdomadaire chauffeurs × jours, courses à affecter en tête, navigation par semaine ISO.
- **Statistiques** : facturé et encaissé par mois sur 12 mois, répartition des courses par statut (Chart.js via Symfony UX), chiffre d'affaires et panier moyen par chauffeur.
- **Distance automatique** : autocomplétion des adresses et calcul de l'itinéraire routier (Géoplateforme de l'IGN, sans clé), détection des aéroports, mise en cache 30 jours. La distance reste modifiable à la main.
- **Paiements** : encaissements partiels ou complets (carte, espèces, virement), refus des trop-perçus, factures à régler, encaissé du mois et reste à encaisser.
- **Avoirs** : une facture émise ne se supprime pas ; l'annuler émet un avoir du même montant (numérotation `A-AAAA-NNNNN`, PDF, e-mail au client). Les paiements en ligne sont remboursés automatiquement via Stripe, les autres sont marqués remboursés après coup ; avoirs et remboursements apparaissent dans les exports comptables.
- **Paiement en ligne** : le client règle sa facture par carte via Stripe Checkout ; le paiement est enregistré par le webhook signé (`/webhooks/stripe`), une seule fois même si Stripe renvoie la notification. Désactivé tant que `STRIPE_SECRET_KEY` est vide.
- **Exports comptables** : factures, encaissements et journal des ventes (411 / 706 / 44571, écritures équilibrées) en CSV pour une période, lisibles par Excel (séparateur `;`, BOM UTF-8, virgule décimale), générés en flux.
- **Tâches planifiées** (Symfony Scheduler) : réservation des trajets réguliers, rappel au client la veille de sa course, relevés des chauffeurs, factures mensuelles des comptes entreprise, relance des factures impayées tous les 15 jours après l'échéance (3 au plus, PDF joint), demande d'avis le lendemain d'une course, alertes d'expiration des documents des chauffeurs et d'entretien des véhicules, expiration des devis, purge des jetons d'API expirés, du journal d'audit (un an) et des livraisons de webhooks (30 jours).
- **Temps réel** (Mercure + Turbo) : le tableau de bord, le planning, les listes et les pages de course se rafraîchissent d'eux-mêmes quand une course change d'état. Chaque profil ne reçoit que ses propres mises à jour (abonnements privés).
- **Réservation en ligne** : création de compte client, réservation avec estimation du prix, suivi des courses et des factures, annulation gratuite jusqu'à une heure avant la prise en charge.
- **Espace chauffeur** : le chauffeur voit ses courses, démarre et termine les siennes uniquement (voters), déclare un client absent, ses péages et ses indisponibilités, relève le compteur de son véhicule et suit ses documents.
- **Comptes** : confirmation de l'adresse e-mail avant la première réservation, mot de passe oublié. Liens signés (HMAC) à durée limitée et à usage unique, sans table de jetons.
- **E-mails** : confirmation de réservation, chauffeur affecté (client et chauffeur), annulation, facture, avoir, devis, rappel de course, relance de facture, demande d'avis, document de chauffeur bientôt expiré. Envoi asynchrone via Messenger.
- **API REST** (`/api/v1`) : jetons d'accès créés depuis « Mon compte » (stockés hachés, révocables, avec expiration), réservation, liste paginée, détail, annulation. Erreurs au format `application/problem+json`, documentation OpenAPI interactive sur `/api/doc`.
- **Double authentification** : chaque compte peut activer un code TOTP (Google Authenticator, FreeOTP…) depuis la page « Sécurité » : QR code, confirmation par un premier code, 8 codes de secours à usage unique (stockés hachés). Un code déjà utilisé est refusé.
- **Journal d'audit** : réservations, affectations, factures, avoirs, paiements, devis, relevés, connexions réussies ou refusées, double authentification et webhooks sont tracés (date, auteur ou « Système », adresse IP). Page « Journal » filtrable et historique sur la fiche de course ; conservation un an.
- **SMS** (Symfony Notifier) : le chauffeur reçoit la course qui lui est affectée et ses annulations ; le client qui l'accepte (case sur sa fiche) est prévenu de l'affectation (chauffeur, véhicule, plaque), du rappel de la veille et des annulations. Numéros normalisés au format international ; transport configurable par `SMS_DSN` (en développement, les SMS arrivent dans Mailpit).
- **Webhooks sortants** : un client (depuis « Mon compte ») ou l'administration enregistre une adresse HTTPS et choisit ses événements (course réservée, affectée, démarrée, terminée, annulée, client absent, facture émise, paiement enregistré). Requête JSON signée selon Standard Webhooks (`Webhook-Id`, `Webhook-Timestamp`, `Webhook-Signature`), envoyée par le worker, retentée 4 fois (1 min à 2 h), historique des livraisons, renvoi manuel, test, désactivation après 10 livraisons en échec. Un client ne reçoit que ce qui concerne ses propres courses ; en production, les adresses du réseau privé sont refusées.
- **Sécurité** : trois profils (`ROLE_ADMIN` sur `/admin`, `ROLE_DRIVER` sur `/chauffeur`, `ROLE_CUSTOMER` sur `/mon-compte`), droits par course et par facture, protection CSRF sur toutes les actions, limitation des tentatives de connexion et des demandes de réinitialisation.

## Installation

```bash
composer install
docker compose up -d database mailer mercure
bin/console doctrine:migrations:migrate -n
bin/console app:demo:load
symfony server:start -d
bin/console messenger:consume async             # envoie les e-mails en file d'attente
bin/console messenger:consume scheduler_default # exécute les tâches planifiées (voir bin/console debug:scheduler)
```

Le hub Mercure de développement écoute sur http://127.0.0.1:3000.

Pour essayer le paiement en ligne, renseigner des clés de test Stripe dans `.env.local` (`STRIPE_SECRET_KEY=sk_test_…`) puis relayer les notifications avec la CLI Stripe : `stripe listen --forward-to 127.0.0.1:8000/webhooks/stripe` (elle affiche le `STRIPE_WEBHOOK_SECRET` à utiliser). Carte de test : 4242 4242 4242 4242.

| Profil | E-mail | Mot de passe |
| --- | --- | --- |
| Administrateur | admin@vtc.local | admin1234 |
| Chauffeur | nicolas.robert@example.com | chauffeur1234 |
| Client | claire.martin@example.com | client1234 |

La démo contient aussi un trajet régulier domicile-bureau pour Claire Martin, des relevés chauffeurs pour les six derniers mois et des courses à affecter avec leurs suggestions. Elle contient enfin une course en cours (Claire Martin avec Nicolas Robert) pour essayer le suivi en direct : connecté en chauffeur sur un téléphone ou avec la géolocalisation simulée du navigateur, « Partager ma position » sur la course ; la carte s'anime côté client et côté back-office. Le compte entreprise « Bernard Conseil » a ses factures mensuelles, et les codes `BIENVENUE10` et `NOEL` sont utilisables.

Les e-mails sont visibles dans Mailpit : http://127.0.0.1:8025.

Pour créer un compte administrateur : `bin/console app:user:create vous@exemple.fr`. Les accès chauffeur et client se créent depuis leur fiche dans le back-office ; un client peut aussi s'inscrire sur `/inscription`.

## Tests

```bash
bin/console doctrine:database:create --env=test
bin/console doctrine:migrations:migrate --env=test -n
bin/phpunit
```

Qualité :

```bash
vendor/bin/php-cs-fixer fix --dry-run --diff     # style (@Symfony, @Symfony:risky, PHP 8.4)
vendor/bin/phpstan analyse                         # niveau max, extensions Symfony, Doctrine et PHPUnit
```

La CI GitHub Actions rejoue ces étapes (plus `composer validate`, les lints du conteneur, du YAML et de Twig, et `doctrine:schema:validate`) sur PostgreSQL 16 à chaque push sur `main` et à chaque pull request. Les tests n'appellent aucun service externe : la cartographie est remplacée par un faux en test fonctionnel, et par `MockHttpClient` en test unitaire ; le hub Mercure publie dans un `MockHttpClient` et les webhooks Stripe sont signés avec un secret de test.

## API

```bash
bin/console app:api-token:create claire.martin@example.com   # ou depuis « Mon compte » > Accès API
curl -H "Authorization: Bearer vtc_…" http://127.0.0.1:8000/api/v1/courses
curl -H "Authorization: Bearer vtc_…" -H "Content-Type: application/json" \
     -d '{"pickupAddress":"Gare de Lyon, Paris","dropoffAddress":"Aéroport Paris-Orly","pickupAt":"2027-01-15T09:30:00+01:00"}' \
     http://127.0.0.1:8000/api/v1/courses
```

Sans `distanceKm`, la distance est calculée à partir des adresses ; sans `toAirport`, l'aéroport est détecté. Documentation complète : http://127.0.0.1:8000/api/doc

## Déploiement avec Docker

Image multi-étapes : PHP 8.4-FPM (Alpine, OPcache avec préchargement, assets compilés) et nginx qui sert `public/`. `compose.prod.yaml` lance PostgreSQL, PHP-FPM, nginx, le hub Mercure (servi par nginx sur `/.well-known/mercure`, même domaine que l'application), le worker Messenger et le Scheduler.

```bash
cp .env.docker.dist .env.docker            # renseigner APP_SECRET, POSTGRES_PASSWORD, MAILER_DSN…
docker compose -f compose.prod.yaml --env-file .env.docker up -d --build
docker compose -f compose.prod.yaml --env-file .env.docker exec php bin/console doctrine:migrations:migrate -n
docker compose -f compose.prod.yaml --env-file .env.docker exec php bin/console app:user:create vous@exemple.fr
```

Les mentions légales des factures se règlent avec les variables `APP_COMPANY_*`.

Le site doit être servi en HTTPS (TLS terminé devant nginx, qui transmet `X-Forwarded-Proto` au hub) : le cookie d'abonnement Mercure porte le préfixe `__Secure-`, et le hub vérifie que l'audience du jeton correspond à son URL publique. Pour le paiement en ligne, déclarer le webhook `https://<domaine>/webhooks/stripe` (événement `checkout.session.completed`) dans le tableau de bord Stripe.

## Architecture

```
src/
├── Shared/      Money : montant en centimes, immuable
├── Pricing/     Strategy (PricingPolicy taggées + PricingResolver), décorateurs de gamme et de journalisation
├── Entity/        Customer, Driver, Vehicle (+ VehicleCategory), Ride (+ RideStatus), Invoice, CreditNote, Payment, User
├── Booking/       RideBooker, RideWorkflow (+ RideMarkingStore), RideReminders, événements RideBooked/Assigned/Started/Cancelled/Completed
├── Planning/      WeekPlanning : grille hebdomadaire calculée sans base de données
├── Reporting/     Statistiques mensuelles et par chauffeur
├── Geo/           AddressSearch et RoutePlanner, implémentés par Geoplateforme (HttpClient + cache)
├── Api/           DTO de requête et vues JSON (les entités ne sont jamais sérialisées)
├── Billing/       InvoiceIssuer, CreditNoteIssuer, numérotation, PaymentRecorder, PaymentRefunder, InvoicePdf (Dompdf), InvoiceReminders, OnlinePayment/ (Stripe)
├── Accounting/    Period et exports CSV (factures, encaissements, journal des ventes)
├── Scheduling/    MainSchedule (Symfony Scheduler) et ses messages
├── Realtime/      RideTopics et RideUpdatePublisher (Mercure, Turbo Streams)
├── Notification/  événements → messages Messenger → e-mails (Mailer + Twig)
├── Security/      AccountProvisioner, inscription, liens signés, voters RideVoter / InvoiceVoter
├── Form/          Formulaires ; réservation, inscription et paiement passent par des DTO
├── Controller/    Admin/ (back-office), Account/ (client), DriverArea/ (chauffeur), Api/ (REST), pages publiques
└── Command/       app:user:create, app:api-token:create, app:demo:load
```

- **Le cycle de vie d'une course est déclaré une seule fois.** La machine à états `ride` (`config/packages/workflow.yaml`, places tirées de l'enum `RideStatus`) décide des transitions possibles pour `RideWorkflow`, le voter d'annulation et les templates (`workflow_can()`). Un *marking store* dédié applique la transition par les méthodes de l'entité, qui gardent leurs propres règles (chauffeur actif, véhicule de la bonne gamme). Diagramme : `bin/console workflow:dump ride --dump-format=mermaid`.
- **Les règles métier vivent dans le domaine.** `Invoice` refuse une course non terminée, un paiement sur une facture annulée, une seconde annulation ; `Payment` ne se rembourse qu'une fois, et seulement après un avoir.
- **La gamme est une majoration, pas une règle de tarif.** Les `PricingPolicy` choisissent le prix de base (la première qui s'applique l'emporte) ; `VehicleCategoryPricing` décore le calculateur pour majorer n'importe lequel de ces prix.
- **Une facture annulée reste une pièce comptable.** L'avoir copie ses montants et ses données client ; les statistiques ignorent les factures annulées et les paiements remboursés, les exports les contre-passent.
- **La facturation est découplée de la réservation.** `RideWorkflow` publie `RideCompleted` sans rien savoir de la facturation. La clôture et l'émission de la facture se font dans la même transaction.
- **Les e-mails ne ralentissent pas les pages.** Les événements métier mettent un message en file (transport Doctrine, dans la même transaction), un worker l'envoie ensuite.
- **Une facture se protège elle-même.** `Invoice::recordPayment()` refuse un montant nul ou supérieur au reste à payer.
- **Les nouveaux tarifs s'ajoutent sans modifier le reste.** Une nouvelle classe qui implémente `PricingPolicy` est découverte automatiquement par le conteneur.
- **L'horloge est injectée** (`ClockInterface`) : les dates sont testables.
- **L'API n'expose pas les entités.** Les entrées passent par `BookRideRequest` (un client ne peut pas choisir un autre client que lui-même), les sorties par des vues en lecture seule ; les règles restent celles du site (voters, `RideBooker`, `RideWorkflow`).
- **Les services externes sont derrière des interfaces.** `Geo\RoutePlanner` et `Geo\AddressSearch` isolent la Géoplateforme : changer de fournisseur ne touche que `Geoplateforme`.
- **Les liens de compte n'ont pas besoin de table.** La signature porte sur le hash du mot de passe (réinitialisation) ou sur la date de vérification : dès que la valeur change, le lien devient invalide.
- **Les effets d'une course sont des écouteurs.** Facture, e-mails et rafraîchissement temps réel réagissent aux mêmes événements de `Booking/` ; ajouter un effet n'oblige pas à modifier le workflow.
- **Un paiement en ligne passe par les mêmes règles qu'un paiement saisi.** Le webhook vérifie la signature, puis confie le montant à `PaymentRecorder` et `Invoice::recordPayment()` ; la référence Stripe rend l'enregistrement idempotent.
- **Une facture regroupe une ou plusieurs courses.** `Invoice::forRide()` et `Invoice::forBusinessAccount()` figent les lignes (JSON) et le destinataire ; une course ne peut être rattachée qu'à une facture, et seulement une fois terminée. L'écouteur de fin de course ignore les clients d'un compte entreprise, que `MonthlyInvoicing` facture en fin de mois.
- **Les majorations sont un décorateur de plus.** `TimeSurchargePricing` majore le prix calculé par les politiques et la gamme ; `TimeSurcharges` porte les règles (jours fériés compris) et sert aussi à figer la majoration sur la course.
- **Le classement des chauffeurs est un calcul pur.** `Dispatch\DriverRanking` ne touche pas la base : il reçoit les candidats et leurs courses du jour, ce qui le rend testable sans noyau ; `DriverSuggestions` ne fait que charger les données.
- **Un code promo ne dépasse jamais son quota.** L'utilisation est comptée par un `UPDATE … WHERE uses_count < max_uses` atomique, dans la transaction de la réservation : deux réservations simultanées ne peuvent pas prendre la dernière.
- **Les tâches planifiées sont des messages.** `MainSchedule` envoie un message toutes les 15 minutes ou chaque jour ; un verrou et un état en cache évitent les doubles exécutions et ne rattrapent que la dernière échéance manquée.
- **Les conditions d'affectation sont vérifiées au bon endroit.** Les documents sont chargés avec le chauffeur : `Ride::assign()` les contrôle à la date de la course. Les indisponibilités demandent une requête : `RideWorkflow` les contrôle, comme les conflits d'horaire. `DriverRanking` applique les mêmes règles pour ne jamais suggérer un chauffeur qui serait refusé.
- **Un devis est un prix ferme.** `Quote` fige le trajet, le prix, la majoration et la TVA ; l'acceptation passe par `RideBooker::bookFromQuote()`, qui crée la course au prix du devis sans le recalculer. Le lien envoyé est signé (`UriSigner`, avec expiration) ; chaque action (accepter, refuser, PDF) a sa propre signature.
- **L'attente se facture à la clôture.** Le temps d'attente passe dans le contexte de la transition `complete` ; `Ride` ajoute le montant à son prix, si bien que factures, statistiques et relevés en tiennent compte sans changement, et la facture le détaille sur une ligne à part.
- **Une course facturable n'est pas forcément une course faite.** `Ride::isBillable()` couvre la course terminée et celle annulée ou manquée avec des frais ; facture, facturation mensuelle et relevé reposent sur cette seule règle (`getBillableAmount()`, `getEndedAt()`). Les frais sont calculés par `Pricing\CancellationPolicy` et passent dans le contexte de la transition, comme l'attente.
- **Les débours ne sont pas du chiffre d'affaires.** `Invoice` sépare `disbursementCents` du total : HT et TVA se calculent sur le reste, les statistiques et le journal des ventes les excluent du 706. Une course dont un frais attend sa validation n'est pas facturée ; la décision de la régulation publie un événement que l'écouteur de facturation reprend.
- **Le journal d'audit écrit hors de l'unité de travail.** `AuditTrail` insère directement par DBAL : il ne déclenche pas de `flush()` des autres entités, tout en restant dans la transaction en cours (une réservation annulée par une erreur n'apparaît pas au journal).
- **Un webhook est une livraison persistée.** Chaque événement crée une `WebhookDelivery` (corps JSON figé, signé à l'envoi) puis un message Messenger ; les nouvelles tentatives sont des messages différés (`DelayStamp`), si bien que l'historique et le renvoi manuel ne dépendent pas de la file.
