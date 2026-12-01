# Plan de validation V5 (scénarios à exécuter après accord)

| Test | Précondition et action | Résultat attendu |
|---|---|---|
| T01 | Visiteur consulte offre publiée puis tente de postuler | Lecture publique ; dépôt refusé sans compte |
| T02 | Candidat utilise le CV d'un autre candidat | Refus ; aucune consommation |
| T03 | Deux demandes concurrentes sur la même offre | Une candidature, un historique initial, un débit au plus |
| T04 | Droit FREE_APPLICATION utilisé = 4 ; deux offres distinctes simultanées | Une gratuite ; seconde payante si légale et solde suffisant, sinon refus ou accès gratuit selon politique |
| T05 | Mode frais interdits, quota utilisé = 5 | Aucun blocage payant |
| T06 | Deux lots de 2 et 8, coût IA 5 | Deux allocations (2,3), même operationKey ; solde 5 |
| T07 | Rejeu de T06 avec même requestKey | Pas de deuxième réservation |
| T08 | Échec IA définitif puis rejeu de restitution | Restitution unique, conservation des traces |
| T09 | Lot expire avant restitution | Pas de crédits disponibles issus du lot expiré |
| T10 | Recruteur traite offre hors périmètre | Refus côté Symfony |
| T11 | Candidat retire candidature | État terminal, pas de restitution |
| T12 | Webhook valide rejoué | Une confirmation et un droit unique |
| T13 | Montant/devise/signature erroné | Aucun droit créé |
| T14 | Renouvellement automatique répété | Une commande par période, créateur NULL autorisé |
| T15 | Remboursements concurrents au-delà du montant | Refus de l'excédent ; aucune double révocation |
| T16 | Prix du service modifié après demande | Coût historique inchangé |
| T17 | IA recruteur/admin | Dépense agence journalisée ; aucun débit candidat |
| T18 | Tentative de décision automatique IA | Aucune transition acceptation/refus automatique |
| T19 | Offre externe | Redirection, aucune candidature interne |
| T20 | Synchronisation interrompue | Ne pas clôturer les offres absentes avant une synchronisation complète réussie |
| T21 | Réouverture offre locale | Nouvelle échéance contrôlée, pas de double débit publication |
| T22 | Changement de paramètres par candidat | Refus ; paramètres non modifiés |
| T23 | Webhook ancien après capture | Pas de régression de statut |
| T24 | Remboursement partiel d’un lot partiellement consommé | Traitement manuel ; historique intact, droits restants selon décision |
| T25 | Deux créations concurrentes du quota gratuit du même mois | Un seul Entitlement FREE_APPLICATION |
| T26 | IA tente de consommer FREE_APPLICATION | Refus, solde inchangé |
| T27 | Candidat lit journal avec une note interne | Aucune note ni motif interne exposé |
| T28 | Responsable offre ou entretien sans rôle recruteur | Refus et historique conservé |
| T29 | Modifier une entrée EDUCATION puis une EXPERIENCE | Types et rubriques préservés |
| T30 | Droit gratuit sans commande ; droit payant sans commande | Gratuit accepté ; payant rejeté |

Scénarios futurs, non exécutés.
