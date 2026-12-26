# 06 — Plan de réalisation et tests

## 1. Ordre de réalisation

Les lots doivent être réalisés dans l'ordre. Un lot n'est validé que lorsque ses tests passent.

### Lot 0 — Dépôt et outillage (Q08)
- Relier le dépôt local à `https://github.com/tojoeugene/lantiban-sav`.
- Mettre en place GitHub Actions (05 §13).
- Rédiger le fichier d'instructions des agents IA (`AGENTS.md`).

**Validation :** une pull request de test déclenche la vérification automatique, qui passe.

### Lot 1 — Projet et accès
- Créer le projet Laravel à partir du kit de démarrage officiel Vue, puis retirer l'inscription, la vérification d'e-mail et la réinitialisation par e-mail (Q06).
- Vérifier Vue, TypeScript, Inertia et Tailwind.
- Installer les outils attendus par la vérification automatique : Pest, Pint, Larastan, ESLint et `vue-tsc`. Configurer les tests sur PostgreSQL, comme en CI (`.github/workflows/ci.yml`).
- Préparer Docker Compose pour le développement.
- Configurer PostgreSQL et Redis.
- Créer la connexion utilisateur et la commande `sav:create-admin` pour le premier administrateur (Q32).
- Créer rôles (dont intervenant, Q21), équipes et membres.
- Créer la liste des permissions et la table de correspondance rôle → permissions (R17).
- Appliquer les permissions côté serveur.
- Générer un nouveau mot de passe depuis la gestion des utilisateurs (Q05).
- Fermer les sessions d'un compte désactivé et garder au moins un administrateur actif (R30, Q33).
- Configurer le fuseau d'affichage et les formats courts des dates (R20, Q30).

**Validation :** connexion, déconnexion, création d'un utilisateur, génération de mot de passe et contrôle des accès.

### Lot 2 — Connexion Telegram
- Créer les exemples d'updates Telegram en JSON et le faux client HTTP (Q07).
- Créer la commande de développement `telegram:poll` (Q07).
- Enregistrer un ou plusieurs bots, avec leur équipe par défaut (R26).
- Protéger les tokens.
- Créer les routes webhook.
- Vérifier le secret webhook.
- Enregistrer les updates et empêcher les doublons.
- Traiter les messages privés.
- Traiter les messages de groupe accessibles.
- Enregistrer les chats et participants.

**Validation :** recevoir un message privé et un message de groupe de test ; renvoyer le même update ne crée pas de doublon. Les tests automatisés passent avec les exemples JSON ; la recette manuelle se fait avec le bot et le groupe de test fournis par le responsable (Q07).

### Lot 3 — Conversations et messages
- Construire la liste des conversations.
- Construire le détail d'une conversation.
- Afficher les messages dans l'ordre.
- Envoyer une réponse.
- Gérer les statuts d'envoi.
- Gérer les notes internes.
- Gérer les réponses à un message.
- Gérer le statut, la priorité et la réouverture des conversations (R25).
- Gérer le compteur de non lus (R27).
- Gérer les pièces jointes prises en charge, avec les limites de R29.
- Mettre à jour en direct la liste et le fil (Reverb), avec le rechargement de secours toutes les 30 secondes (Q49).

**Validation :** un agent autorisé peut lire, répondre et ajouter une note ; la note n'est jamais envoyée à Telegram.

### Lot 4 — Tickets et clients
- Créer les clients et identités Telegram.
- Créer les tickets, avec leur numéro (R28), depuis une conversation ou sans conversation (Q20), pour n'importe quelle équipe (Q25).
- Associer plusieurs messages à un ticket, ajouter des messages à un ticket existant, lier un message à plusieurs tickets (R31, Q18, Q19).
- Gérer statuts, priorités et échéance, avec l'état « en retard » calculé (Q23).
- Gérer les commentaires internes de ticket (R32, Q24).
- Construire les listes (vues Mes tickets, Mes demandes, Mon équipe, Non affectés ; filtre En retard) et le détail des tickets.
- Vue intervenant : messages liés seulement, sans accès à la conversation (Q21).
- Conserver l'historique.

**Validation :** créer un ticket depuis plusieurs messages, y ajouter une relance, créer un ticket sans conversation pour l'équipe Direction, vérifier les liens, l'échéance et les commentaires après rechargement.

### Lot 5 — Équipes et organisation
- Affecter les conversations et tickets avec le service d'affectation partagé et l'historique des deux côtés (Q09).
- Gérer les tags.
- Gérer les mentions internes et Telegram.
- Ajouter les notifications internes.
- Ajouter les réponses prédéfinies.
- Construire le tableau de bord, avec « Mes tâches », « Mes conversations » et « Mes demandes ».
- Construire l'écran Charge de l'équipe (Q22).
- Notifier le demandeur d'un ticket à chaque changement de statut (Q25).
- Diffuser en direct les événements de ticket sur `team.{id}.tickets` et `user.{id}` (Q53).

**Validation :** vérifier les droits, les notifications, les affectations, la persistance des tags et les chiffres de la charge de l'équipe.

### Lot 6 — Production
- Configurer Nginx et HTTPS.
- Déployer les conteneurs.
- Configurer les workers et le scheduler.
- Configurer Reverb.
- Configurer les sauvegardes.
- Tester la restauration.
- Tester les erreurs Telegram.
- Vérifier les journaux et la reprise après redémarrage.
- Reprendre le travail perdu et contrôler l'état par `sav:health` (Q82).
- Écrire la procédure de mise à jour, de retour arrière et le guide d'exploitation (Q83).
- Faire la recette avec le bot de test, puis ouvrir sur une base vide (Q80).

**Validation :** l'application est accessible en HTTPS, les workers redémarrent automatiquement et les parcours principaux fonctionnent en production.

## 2. Tests fonctionnels obligatoires

### Comptes et droits
- Un utilisateur non connecté ne peut accéder aux pages privées.
- Un agent ne peut pas modifier les rôles.
- Un observateur ne peut pas envoyer de réponse.
- Un agent ne peut pas lire un élément hors de son périmètre.
- Un utilisateur désactivé ne peut plus se connecter.
- La désactivation ferme une session déjà ouverte et diffuse `session.terminated` sur le canal personnel du compte ; son abonnement suivant est refusé (Q49).
- Abonnement aux canaux temps réel, pour chaque rôle : canal d'une conversation hors périmètre, canal d'une autre équipe, canal personnel d'un autre utilisateur, compte désactivé et intervenant refusés (Q49).
- Chaque ligne de la matrice des droits (R17) est vérifiée pour chaque rôle.
- Après génération d'un nouveau mot de passe, l'ancien est refusé.
- Les pages d'inscription et de réinitialisation du mot de passe n'existent pas.
- Au-delà de 5 tentatives de connexion par minute, les essais sont bloqués.
- Un intervenant ne peut ouvrir ni la liste ni le détail d'une conversation, même par l'URL (Q21).
- Un agent n'accède pas à l'écran Charge de l'équipe (Q22).

### Telegram entrant
- Message privé texte.
- Message de groupe texte.
- Message dans un sujet/topic : une conversation par sujet, une pour le groupe hors sujet ; nom du sujet enregistré à sa création puis à son renommage (Q36, Q39).
- Message édité : un seul message, contenu et date de modification à jour, date d'origine, non-lus et statut inchangés ; original inconnu enregistré comme message entrant (Q35, Q40).
- Message avec pièce jointe prise en charge : au Lot 2, message avec son type et sa légende, pièce jointe `pending` avec la référence du fichier, sans appel à Telegram ; téléchargement et affichage au Lot 3 (Q40).
- Message sans texte ni fichier (position, contact) : enregistré avec son seul type, sans contenu, compté comme non lu (Q40).
- Update reçue deux fois.
- Bot retiré d'un groupe puis ré-ajouté : statut et date de départ du bot enregistrés puis effacés ; conversation, statut et messages inchangés (Q34).
- Messages de service d'arrivée et de départ : membres mis à jour, aucun message, non-lus et statut inchangés (Q34, Q39).
- Token invalide.
- Update mal formée.
- Publication de canal enregistrée avec le statut `ignored`, sans conversation créée.
- Nouvelle conversation rattachée à l'équipe par défaut du bot.
- Message entrant dans une conversation fermée : la conversation se rouvre.
- La commande `telegram:poll` refuse de s'exécuter en production.

### Telegram sortant
- Envoi réussi.
- Erreur Telegram.
- Limitation 429 avec retry_after.
- Redémarrage d'un worker pendant un envoi : le message passe en échec « Envoi incertain », sans second appel à Telegram (Q27).
- Deux réponses enregistrées coup sur coup dans un même chat partent dans cet ordre (Q28).
- Vérifier qu'une note interne ne déclenche aucun appel Telegram.
- Chat où notes et réponses se mêlent : seules les réponses atteignent Telegram, les notes restent sans statut d'envoi (Q46).
- « Réessayer » sur une réponse en échec : le même message repart, sans doublon (Q41).
- Réponse à un message que Telegram ne trouve plus : envoyée sans citation (Q41).
- Erreur 5xx quatre fois : 3 nouvelles tentatives (5 s, 30 s, 120 s), puis échec « Telegram ne répond pas. Réessayez plus tard. » ; délai de réponse dépassé : « Envoi incertain », sans second appel (Q45).

### Conversations
- Affichage chronologique.
- Réponse à un message.
- Affectation à une équipe.
- Affectation à un agent de l'équipe.
- Refus d'une affectation incohérente.
- Historique d'affectation d'une conversation.
- Fermeture, réouverture et changement de priorité.
- Note interne : enregistrée avec son auteur, non-lus, date du dernier message et statut inchangés ; note vide refusée (Q41, Q46).
- Statut ou priorité déjà en place : rien ne change, aucune ligne d'historique ; valeur inconnue refusée (Q46).
- Compteur de non lus : augmente à la réception, revient à zéro à l'ouverture ou à la réponse.
- Consultation par un utilisateur non autorisé.
- Affectation, transfert et « M'affecter » pour chaque rôle ; superviseur vers une équipe étrangère, agent sans droit de répondre et élément déjà pris refusés ; affectation identique sans écriture ; une seule ligne ouverte après deux réaffectations simultanées ; statut, non-lus et tickets liés inchangés (Q61). Élément transféré ou pris entre l'ouverture du dialogue et l'enregistrement : droits revérifiés et `from` exact ; responsable désactivé gardé par une demande identique ; phrases d'historique (Q70). Mêmes tests pour un ticket, pour les cinq rôles, libre et déjà affecté ; après une réaffectation, accès perdu (404 sur le ticket, le fichier et l'aperçu d'un message lié) ou gardé (membre, demandeur) par l'ancien responsable, et gagné par le nouveau ; `A` et `?` sans effet dans un champ ou un dialogue (Q71).
- Tag conservé après rechargement, jamais envoyé à Telegram ; nom en double refusé sans tenir compte de la casse ; suppression sans perte d'élément ; historique des fiches (Q66).
- Ajout d'un tag supprimé refusé, création de ticket comprise ; retrait répété sans effet ni ligne d'historique (Q76).
- Réponse prédéfinie insérée au curseur sans effacer la saisie ni créer de message ; gestion refusée à l'agent (Q67).
- Réponse prédéfinie insérée sans espace ajouté et sans effacer une sélection ; `@` inséré sans menu ; mention déjà choisie décalée, envoyée en texte simple si un mot lui est collé (Q77).

### Mentions et notifications
- Notification du responsable, de l'ancien responsable qui voit encore l'élément et du demandeur ; aucune pour l'auteur, un compte désactivé, un compte hors périmètre ou une équipe sans agent ; une seule si le traitement est relancé ; élément devenu inaccessible sans lien ni numéro ; notification d'autrui introuvable (Q62). Aucune si seule l'équipe change ; deux réaffectations identiques à la suite donnent deux notifications ; clic après perte d'accès : lue, retour à la page des notifications (Q72).
- Mention interne d'une note et d'un commentaire : notification sans texte, aucun appel Telegram ; collègue qui ne voit pas l'élément refusé (Q64). Position exacte après un emoji et des espaces retirés ; compte renommé, texte modifié ou `@` collé à un mot : texte simple, sans notification ; nom contenant du HTML affiché tel quel ; note avec octet nul refusée sans erreur 500 (Q74).
- Mention Telegram : `text_mention` avec positions UTF-16 exactes (emoji, espaces retirés, légende) ; membre parti refusé ; relance avec les mêmes entités ; réponse sans mention inchangée (Q65). Réponse avec fichier, mention et retour à la ligne : positions exactes ; nom contenant `@` ; `@` devant un nom mentionné sans nom d'utilisateur, absorbé à l'insertion et refusé s'il est tapé ensuite ; mention dans une discussion privée refusée (Q75).

### Tickets
- Création depuis un message.
- Création depuis plusieurs messages.
- Numéro de ticket au bon format, sans doublon lors de créations simultanées.
- Changement de statut.
- Changement de priorité.
- Réaffectation.
- Historique de création et de modification.
- Refus d'accès direct à un ticket non autorisé.
- Création sans conversation, affectée directement à un agent (Q20).
- Création pour une équipe dont le créateur n'est pas membre ; le créateur garde l'accès au ticket (Q25).
- Ajout d'un message à un ticket existant de la même conversation ; refus pour un ticket d'une autre conversation (Q18).
- Un même message lié à deux tickets (Q19).
- Ticket en retard : échéance passée et statut ni résolu ni fermé ; plus en retard une fois résolu (Q23). Un ticket dû le 10 n'est pas en retard le 10 à 23:59, heure de Madagascar, et l'est le 11 à 00:00 (Q29).
- Commentaire interne : visible par ceux qui voient le ticket, aucun appel Telegram (Q24).
- Un intervenant voit les messages liés à son ticket, change son statut et le commente ; il ne peut pas créer de ticket (Q21).
- Création refusée sans titre ou sans équipe, ou avec un responsable hors de l'équipe ; ticket créé « Résolu » avec sa date de résolution ; une note interne ne se lie à aucun ticket ; plus de 50 messages refusés ; messages déjà liés ignorés (Q51).
- Pastilles et « Tickets de cette conversation » limités aux tickets visibles par l'utilisateur (Q51).
- Création refusée sans rien enregistrer ni consommer de numéro (titre de 201 caractères, priorité inconnue, échéance `2026-02-30`) ; ticket créé « Fermé » avec sa seule date de fermeture ; préfixe changé sans renuméroter (`TST-000003`) ; `ticket.created` puis `ticket.assigned` et une ligne `ticket_assignments` même sans responsable ; « Tickets liés » de la fiche client limités au périmètre (Q55).
- Création depuis des messages refusée sans rien enregistrer ni consommer de numéro (aucun message, 51 messages, note interne, message d'une autre conversation) ; ajout vers un ticket d'une autre conversation ou sans conversation « introuvable » ; client proposé seulement pour une fiche commune ; `ticket.created` avec les identifiants des messages ; panneau de contexte limité aux 50 tickets visibles les plus récents (Q56).
- Toute transition de statut permise ; dates de résolution et de fermeture renseignées puis effacées ; statut déjà en place sans ligne d'historique ; historique affiché dans le ticket (Q52).
- Modification par un agent (échéance vidée, client changé) sans toucher l'équipe ni le responsable ; intervenant et observateur refusés (403), agent d'une autre équipe 404 ; modification sans changement sans écriture ; « Fermé » puis « Résolu » efface la date de fermeture ; `ticket.updated` sans texte du titre ; phrases de l'historique (Q57).
- Commentaire vide ou de plus de 4 096 caractères refusé ; commentaire du demandeur hors de l'équipe du ticket accepté (Q52).
- Commentaire sur un ticket « Fermé » accepté sans changer son statut ni `updated_at` ; requête avec fichier refusée ; `ticket.comment_added` sur le ticket, sans texte ; réponses, notes et commentaires sur un ticket lié à une conversation : seules les réponses atteignent le faux Telegram (Q58).
- Vues Mes tickets, Mes demandes, Mon équipe, Non affectés et Tous, combinées aux filtres, limitées au périmètre ; compteur de navigation des tickets ouverts de l'utilisateur (Q53).
- `vue=tous` forcée par un agent : vue par défaut ; `statut=new,inconnu` ne garde que « Nouveau » ; un agent hors de l'équipe choisie est ignoré ; un superviseur Logistique qui filtre sur Support ne voit que les tickets Support de son périmètre (ceux qu'il a demandés) ; page au-delà de la dernière renvoyée à la dernière avec la vue et les filtres ; même nombre de requêtes pour 3 et 50 lignes (Q59).
- Un superviseur d'une autre équipe voit les messages liés au ticket sans lien vers la conversation ; le rappel d'un message cité non lié est omis ; la pièce jointe d'un message lié se télécharge, celle d'un message non lié renvoie 404 (Q53).
- Un intervenant ne lit que les messages liés à ses tickets : chaque chemin de lecture (détail, fichier et aperçu, conversations, fiches clients et participants, compteurs, canaux, signaux sur le canal personnel) est vérifié ; un message lié au seul ticket d'une autre équipe, une note liée en base et une photo non liée du même envoi restent cachés ; un ticket réaffecté hors du périmètre retire ses messages et ses fichiers ; le fil d'un agent ne change pas (Q60).
- Le demandeur reçoit une notification au changement de statut (Q25).
- Charge de l'équipe : les nombres correspondent aux tickets en base, limités aux équipes du superviseur (Q22).
- Charge : seuls les éléments de l'équipe choisie sont comptés ; compte désactivé ou retiré affiché tant qu'il garde des éléments ; chaque nombre égale le total de la liste ouverte ; équipe étrangère introuvable (Q69).
- Charge : le lien d'un ancien membre ouvre ses seuls tickets, un agent sans ticket ni conversation ouverte dans l'équipe choisie reste ignoré ; affectation d'un ticket pris entre-temps refusée sans écriture, même par le membre choisi ; membre désactivé ou retiré entre-temps refusé ; même nombre de requêtes pour 3 et 30 membres (Q79).
- Tableau de bord : chaque chiffre égale la base et le total de la liste ouverte, pour chaque rôle ; ordre de « Mes tâches » ; « Tout mon périmètre » limitée au périmètre ; observateur sans listes de travail (Q68). Ordre des autres listes ; `vue=perimetre` ouverte par un administrateur : « Tous » ; « Non affectées » et « Fermée » : liste vide (Q78).
- Événements de ticket et d'affectation : canaux et charge mince par action, rien sur le canal de la conversation, dernier signal à l'ancien responsable, intervenant abonné aux tickets de ses équipes seulement (Q63).
- Ancien responsable désactivé ou sans la permission de voir l'élément : aucun signal ; élément ouvert devenu inaccessible : retour à la liste, sans page d'erreur ; dernière page d'une liste vidée en direct : retour à la dernière page existante (Q73).

### Clients et participants
- Un participant dans plusieurs groupes.
- Changement de username.
- Association d'un participant à un client.
- Plusieurs identités Telegram associées à un client.
- Fiche client visible par tous ; conversations et tickets liés filtrés selon le périmètre (Q04).
- Fiche sans nom refusée ; lien déjà existant refusé ; lien retiré sans supprimer le participant ; intervenant et observateur en lecture seule ; client proposé à la création d'un ticket seulement si tous les auteurs choisis mènent à la même fiche (Q50).
- Dialogue « Lier à un client » limité à 20 fiches ; liaison en double simultanée réduite à un lien ; conversations liées triées par dernier message, 50 au plus ; groupe quitté marqué « Parti » ; `customer.updated` sans valeurs, et aucune ligne sans changement (Q54).

### Fichiers
- Téléchargement par un utilisateur autorisé.
- Refus pour un utilisateur non autorisé.
- Fichier reçu de plus de 20 Mo : mention affichée, conversation non bloquée.
- Fichier envoyé de plus de 20 Mo : refusé avec un message clair.
- Type de fichier non pris en charge.
- Aperçu d'une image servi en ligne seulement à un utilisateur autorisé ; récupération en échec affichée sans bloquer la conversation (Q42).
- Récupération d'un fichier reçu : mise en file `default` après la réception, sans appel à Telegram pour une pièce jointe déjà traitée ; `too_large` sans `getFile` au-delà de la limite annoncée ; `failed` après 3 tentatives, erreur et journaux sans token ni adresse ; type lu dans le contenu (une image SVG ou un fichier HTML ne s'affiche jamais en ligne) ; nom du fichier téléchargé nettoyé ; accès refusé (404) par rôle et par équipe sur le téléchargement et l'aperçu (Q47).
- Fichier envoyé : image JPEG en `sendPhoto`, PDF, document Word et PNG de 12 Mo en `sendDocument`, avec la légende ; exécutable renommé `.pdf`, deux fichiers, légende de 1 025 caractères et fichier de 21 Mo refusés sans message ni fichier stocké ; note avec fichier refusée sans appel à Telegram ; refus de Telegram puis « Réessayer » qui renvoie le même fichier ; fichier absent du disque : échec `file_missing` sans appel ; identifiant de fichier Telegram enregistré ; fichier envoyé téléchargeable par l'équipe, 404 pour une autre équipe ; journaux sans contenu, nom, légende ni token (Q48).

### Production
- Pile de production démarrée en local : HTTP redirigé vers HTTPS, seuls 80 et 443 publiés, temps réel en WSS, origine étrangère refusée, cookie `Secure`, réglage manquant ou dangereux refusé sans afficher sa valeur (Q80).
- Fichier de plus de 20 Mo refusé par le message de l'application, pas par Nginx (Q48).
- Redis, worker ou pile entière redémarrés pendant le travail : rien de perdu, aucun second envoi ; travail de plus de 10 minutes remis en file ; update `failed` rejoué sans doublon ; message reçu traité pendant l'envoi d'un fichier (Q82).
- `sav:health` : tout va bien, puis chaque composant arrêté tour à tour est nommé avec un code non nul (Q82).
- Sauvegarde puis restauration sur une pile vide : mêmes données et pièces jointes, token de bot lisible avec la même `APP_KEY` ; réponse `pending` devenue « Envoi incertain » sans appel à Telegram ; base non vide refusée sans confirmation ; sauvegarde illisible sans sa clé (Q81).
- Mise à jour et retour arrière répétés en local ; sauvegarde ou migration en échec : version précédente en service (Q83).

## 3. Tests techniques obligatoires

- Toutes les migrations passent sur une base vide.
- Les contraintes d'unicité empêchent les doublons.
- Les traitements d'updates sont idempotents.
- Les opérations qui modifient plusieurs données utilisent des transactions adaptées.
- Les permissions sont testées côté serveur.
- Les jobs en échec sont visibles et diagnostiquables.
- Les tests automatisés passent avant chaque livraison.
- Les événements temps réel ne sont diffusés qu'aux utilisateurs autorisés et ne contiennent que des identifiants (Q28) : un événement par action sur les canaux prévus, aucun texte, nom ni nom de fichier dans la charge, aucun événement pour une transaction annulée, et une action qui réussit même si Reverb est arrêté (Q49).
- Aucune requête HTTP réelle vers Telegram pendant les tests (`Http::preventStrayRequests()`).
- Le fichier des enums TypeScript est à jour (Q28).

## 4. Consignes pour les agents IA

Avant de coder :
1. Lire [README](README.md).
2. Lire [01 — Besoins](01-besoins-et-acceptation.md).
3. Lire [02 — Règles métier](02-regles-metier.md).
4. Lire [05 — Architecture](05-architecture-et-deploiement.md) et le [socle d'architecture](../_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md) (décisions AD-n et conventions communes à tous les lots).
5. Lire [07 — Questions ouvertes](07-questions-ouvertes.md) pour les décisions et leurs interprétations.
6. Lire le document correspondant au lot à réaliser.
7. Pour toute interface : lire le contrat UX, [`DESIGN.md`](../_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md) et [`EXPERIENCE.md`](../_bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md), et consulter la [maquette cliquable](../_bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html).

Pendant le développement :
- Travailler sur un lot à la fois.
- Ne pas modifier le périmètre.
- Ne pas remplacer les choix techniques.
- Ajouter les tests avec le code.
- Ne pas dupliquer les règles métier.
- Signaler toute contradiction ou décision manquante avant d'inventer une solution.

À la fin de chaque lot, fournir :
- fichiers créés ou modifiés ;
- migrations ajoutées ;
- tests exécutés et résultats ;
- commandes nécessaires ;
- points restant à traiter ;
- confirmation explicite des critères d'acceptation vérifiés.

## 5. Conditions de livraison V1

La V1 est livrable lorsque :
- les fonctionnalités F01 à F19 sont réalisées ;
- les tests fonctionnels et techniques passent ;
- les droits sont contrôlés côté serveur ;
- les messages et notes internes ne sont jamais confondus ;
- les envois Telegram sont confirmés ou signalés en échec ;
- les sauvegardes sont opérationnelles et une restauration a été testée ;
- le déploiement et la procédure de mise à jour sont documentés.
