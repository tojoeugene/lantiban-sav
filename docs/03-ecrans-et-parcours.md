# 03 — Écrans et parcours

Ce document décrit uniquement les écrans nécessaires aux fonctionnalités du cahier des besoins.

Le rendu visuel et le comportement détaillé (états vides, erreurs, raccourcis, textes) sont fixés par le contrat UX : [`_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md`](../_bmad-output/initiative-sav-v1/ux-system-sav/DESIGN.md) et [`EXPERIENCE.md`](../_bmad-output/initiative-sav-v1/ux-system-sav/EXPERIENCE.md), illustrés par la [maquette cliquable](../_bmad-output/initiative-sav-v1/ux-system-sav/mockups/prototype/index.html). Ce document fixe **quoi** afficher ; le contrat UX fixe **comment**. En cas de contradiction sur le fond, ce document l'emporte.

## 1. Connexion
Champs :
- Adresse e-mail (Q05).
- Mot de passe.

Actions :
- Se connecter.
- Se déconnecter.

Ne pas ajouter d'inscription publique ni de lien « mot de passe oublié ». En cas d'oubli, l'administrateur génère un nouveau mot de passe (§6).

## 2. Tableau de bord
Afficher :
- Nombre de conversations ouvertes.
- Nombre de conversations non affectées.
- Nombre de conversations urgentes.
- Nombre de tickets ouverts.

Les chiffres doivent respecter les droits et le périmètre de l'utilisateur connecté.

Afficher aussi :
- **Mes tâches :** tickets affectés à l'utilisateur, en retard et urgents d'abord.
- **Mes conversations :** conversations ouvertes affectées à l'utilisateur, s'il peut répondre.
- **Mes demandes :** tickets ouverts créés par l'utilisateur et confiés à quelqu'un d'autre (Q25).

Pour un intervenant (Q21), les quatre chiffres deviennent : mes tickets ouverts, en retard, urgents, non affectés de mon équipe ; la zone « Non affectés dans mon équipe » propose « M'affecter ».

Chaque chiffre ouvre la liste qui compte les mêmes éléments. Les listes montrent 10 lignes et leur total. « Mes tâches » : en retard, puis priorité décroissante, puis échéance la plus proche. « Mes demandes » comprend les tickets sans responsable. L'observateur voit les chiffres sans les listes de travail (Q68).

« Mes demandes » et « Non affectés dans mon équipe » suivent l'ordre de « Mes tâches ». Chaque liste a un lien « Tout voir » ; celui de « Mes demandes » ouvre la vue du même nom sur les tickets en cours, qui compte aussi ceux que l'utilisateur s'est affectés. Listes vides : « Aucune tâche en cours. », « Aucune conversation affectée. », « Aucune demande en cours. », « Aucun ticket non affecté. ». Qui ne peut ni répondre ni changer le statut d'un ticket lit « Lecture seule » et « Vous consultez les conversations et tickets de votre périmètre sans pouvoir agir. » à la place des listes. Chiffres : « Conversations ouvertes », « Non affectées », « Urgentes », « Tickets ouverts » ; sans accès aux conversations, « Mes tickets ouverts », « En retard », « Urgents », « Non affectés (équipe) » (Q78).

## 3. Conversations

### 3.1 Liste
Afficher pour chaque conversation :
- Nom du participant ou nom du groupe.
- Type : privé ou groupe.
- Dernier message et date.
- Équipe et agent affectés, si présents.
- Statut (ouverte, fermée) et priorité de la conversation (R25).
- Nombre de messages non lus (R27).

Filtres indispensables :
- Conversations privées / groupes.
- Équipe.
- Agent responsable.
- Conversations non affectées.

Le dernier message est le dernier message entrant ou la dernière réponse, jamais une note. La liste est triée par date du dernier message, la plus récente en tête, les conversations avec non-lus d'abord à date égale, et affiche 50 lignes par page. Nom affiché : prénom et nom du participant, sinon `@nom d'utilisateur`, sinon « Participant » et son identifiant Telegram ; titre du groupe, sinon « Groupe » et son identifiant Telegram. L'entrée « Conversations » de la navigation affiche le nombre de conversations ouvertes du périmètre (Q43).

Une conversation sans dernier message vient en fin de liste, sans aperçu ni date. L'aperçu montre le début du texte (100 caractères au plus), sinon le type du message en toutes lettres (« Photo », « Position »). Le menu « Équipe » propose les équipes du périmètre (toutes avec l'accès global), le menu « Agent » les membres de ces équipes ; une valeur de filtre invalide dans l'URL est ignorée ; les membres désactivés restent dans le menu « Agent », et une page au-delà de la dernière renvoie à la dernière page (Q44).

La liste se filtre aussi par statut (`statut`) et par priorité (`priorite`, une ou plusieurs valeurs), pour ouvrir les chiffres du tableau de bord et de la charge (Q68). « Non affectées » avec le statut « Fermée » donne une liste vide (Q78).

### 3.2 Détail
Afficher :
- En-tête avec le nom du contact ou du groupe.
- Historique chronologique.
- Auteur et date de chaque message.
- Différence visuelle entre message Telegram entrant, réponse envoyée et note interne.
- Pièces jointes prises en charge.
- Champ de réponse.
- Action pour ajouter une note interne.
- Action pour affecter ou transférer la conversation.
- Action pour fermer ou rouvrir la conversation et changer sa priorité (R25).
- Action pour sélectionner des messages, puis « Créer un ticket » ou « Ajouter à un ticket existant » de cette conversation (Q18).
- Sous chaque message lié à un ticket, une pastille par ticket (numéro et statut) ; un message peut en porter plusieurs (Q19).
- Panneau de contexte : participant ou membres du groupe, client lié, tickets de cette conversation, historique. Le participant et chaque membre mènent à leur fiche participant ; « Lier à un client » n'apparaît que sans fiche liée, sinon « Aucun client lié. » sans permission de lier (Q54).
- Tags internes. Ajout et retrait sans message de confirmation ; un agent lit « Seuls les administrateurs et superviseurs créent des tags. » (Q76).

Pour un groupe avec sujets/topics, afficher le sujet concerné et ne pas mélanger les messages de sujets différents. Un sujet dont le nom est inconnu s'affiche « Sujet n° » et son identifiant de sujet (Q36, Q43).

Le fil affiche les 50 derniers messages ; « Afficher les messages précédents » charge les 50 d'avant (Q43). Les images s'affichent en aperçu, les autres fichiers en carte avec « Télécharger » ; un fichier non récupéré affiche « Le fichier n'a pas pu être récupéré. ». L'aperçu et la carte montrent le nom (sinon « Fichier »), le type du message (« Photo », « Document »…), la taille (« 220 Ko », « 1,2 Mo ») et « Télécharger » ; un fichier en attente affiche « Récupération du fichier… », un fichier trop volumineux une carte en pointillés « Fichier trop volumineux pour être récupéré (limite 20 Mo). » ; la légende s'affiche sous la pièce jointe ; un changement de statut apparaît en direct (Q47, Q49). Un message sans texte ni fichier affiche son type (« Position », « Contact »…) avec « À consulter dans Telegram » (Q42).

Le fil classe les messages par date Telegram, sinon par date d'enregistrement (note interne, réponse en attente), puis par ordre d'enregistrement ; ses séparateurs de jour affichent « Aujourd'hui », « Hier », sinon la date complète du jour. Le rappel d'un message cité montre son auteur et le début de son texte, sinon son type. Le panneau de contexte d'un groupe affiche le bot, le sujet éventuel et les membres présents (sans date de départ), triés par nom, sans répéter le bot (Q44). Le bot s'affiche « nom · @nom d'utilisateur » ; sans participant ou utilisateur connu, l'auteur d'un message s'affiche « Participant inconnu » ou « Utilisateur inconnu » (Q44). Le fil remonte de 20 blocs de 50 messages au plus (1 000 messages), sans erreur au-delà : le plafond demandé est ramené à 20 (Q44).

Le composeur (onglet « Répondre sur Telegram », placeholder « Écrire une réponse à {nom}… », « Ctrl + Entrée pour envoyer », bouton « Envoyer ») n'apparaît qu'à qui peut répondre. « Répondre à ce message » cite un message qui porte un identifiant Telegram ; « Annuler la citation » la retire. Erreurs sous le champ : « Saisissez une réponse. », « La réponse ne doit pas dépasser 4 096 caractères. », « Ce message ne peut pas être cité. ». Sous chaque réponse : « Envoi en cours… », « Envoyé » ou « Échec de l'envoi · Réessayer » avec l'indication française du motif (Q41, Q45). À partir de deux réponses en échec parmi les messages affichés, une bannière en haut du fil indique « {n} réponses n'ont pas été envoyées. Réessayez sous chaque réponse en échec. » (Q45).

L'onglet « Répondre sur Telegram » propose « Joindre » avec la mention « 20 Mo maximum » ; l'onglet « Note interne » ne le propose pas. Le fichier choisi s'affiche avec son nom, sa taille et « Retirer le fichier » ; un fichier de plus de 20 Mo est refusé dès sa sélection. Une réponse peut porter un fichier sans texte ; le texte devient sa légende. Erreurs sous le champ : « Le fichier dépasse 20 Mo. », « Ce type de fichier n'est pas accepté. », « Joignez un seul fichier. », « La légende ne doit pas dépasser 1 024 caractères. », « Le fichier n'a pas pu être reçu. Réessayez. ». Le fichier envoyé s'affiche dans le fil comme un fichier reçu. Un fichier disparu du disque avant l'envoi affiche sous la réponse « Le fichier joint est introuvable. Joignez-le à une nouvelle réponse. » (Q48).

Le composeur s'affiche à qui peut répondre ou ajouter une note, avec les seuls onglets permis ; chaque onglet garde son propre texte. L'onglet « Note interne » (fond jaune, `N`) affiche le placeholder « Note visible uniquement par l'équipe. Elle ne sera jamais envoyée sur Telegram. », l'aide « Ctrl + Entrée pour ajouter » et le bouton « Ajouter la note » ; erreurs sous le champ : « Saisissez une note. », « La note ne doit pas dépasser 4 096 caractères. ». « Répondre à ce message » et `R` ouvrent l'onglet « Répondre sur Telegram ». Une note s'affiche à sa place dans le fil avec « Note interne · jamais envoyée au client ». Pour qui peut changer statut et priorité, l'en-tête du fil affiche « Fermer » (conversation ouverte) ou « Rouvrir » (conversation fermée) et le menu « Priorité » (Basse, Normale, Haute, Urgente) ; ils sont absents sinon. Après une fermeture : « Conversation fermée. Elle se rouvrira au prochain message du client. » ; après une réouverture : « Conversation rouverte. » (Q46).

« Sélectionner des messages » (`S`) affiche une case sur chaque message entrant et chaque réponse, jamais sur une note ; la barre du bas indique « {n} messages sélectionnés » avec « Créer un ticket », « Ajouter à un ticket existant » et « Annuler », 50 messages au plus. « Ajouter à un ticket existant » propose les tickets visibles de la conversation, les plus récents d'abord. Une pastille (numéro et statut) apparaît sous un message pour chaque ticket lié que l'utilisateur voit ; « Tickets de cette conversation » liste ces mêmes tickets. Le mode sélection est absent pour qui ne peut ni créer de ticket ni ajouter de messages (Q51).

La barre s'affiche dès l'ouverture du mode : « Aucun message sélectionné » (boutons inactifs), « 1 message sélectionné », « {n} messages sélectionnés » ; à 50, les autres cases sont inactives. `S` ouvre le mode, `T` ouvre la création quand un message est coché, « Annuler » et `Échap` le ferment ; changer de conversation le ferme. « Ajouter à un ticket existant » est inactif sans ticket visible dans la conversation. Au survol d'un message entrant ou d'une réponse, « Créer un ticket à partir de ce message » ouvre le dialogue avec ce seul message, hors du mode sélection. La pastille affiche « {numéro} · {statut} » et ouvre le ticket ; les pastilles sont triées par la partie numérique du numéro. Le panneau de contexte affiche « Tickets de cette conversation ({n}) » et les 50 plus récents (numéro, statut, titre), sinon « Aucun ticket. ». Refus : « Choisissez au moins un message. », « Choisissez 50 messages au plus. », « Ces messages ne peuvent pas être liés à un ticket. » (Q56).

« Affecter » (`A`) ouvre un dialogue Équipe puis Agent (« Personne en particulier », puis les membres actifs qui peuvent répondre) ; un superviseur n'y voit que ses équipes. « M'affecter » apparaît sur une conversation sans agent de son équipe. Textes : « Conversation affectée à {agent ou équipe}. », « Cette conversation est déjà affectée à {nom}. », « Cet agent n'appartient pas à l'équipe choisie. », « Cet agent ne peut pas traiter les conversations. », « Choisissez une de vos équipes. ». Le panneau de contexte montre les 50 dernières actions de la conversation (Q61).

Le dialogue s'intitule « Affecter la conversation », avec « Annuler » et « Enregistrer » ; « M'affecter » est un bouton de l'en-tête, à côté d'« Affecter ». Sans équipe choisie : « Choisissez une équipe. ». Changer d'équipe remet « Personne en particulier ». Si l'agent en place ne peut plus être choisi, le dialogue présélectionne « Personne en particulier » et affiche « {nom} ne peut plus recevoir cette conversation. ». Une demande identique ferme le dialogue sans message. L'historique dit « a affecté la conversation à {équipe} · {agent} », « a réaffecté la conversation de {équipe} · {agent} à {équipe} · {agent} » quand elle avait un responsable, « a fermé la conversation », « a rouvert la conversation » et « a changé la priorité de {ancienne} à {nouvelle} » ; vide : « Aucune action enregistrée. » (Q70).

`A` ouvre « Affecter » sur la conversation ou le ticket ouvert, seulement pour qui peut l'affecter ; `?` ouvre « Raccourcis clavier » depuis toute page, avec les seuls raccourcis utiles à l'utilisateur sur cette page et un bouton « Fermer ». Aucun raccourci n'agit dans un champ, un menu ou un dialogue ouvert (Q71).

Dans une note, `@` propose les collègues qui voient la conversation (Q64) ; dans une réponse à un groupe, `@` propose ses membres présents (Q65). Refus : « Ce collègue n'a pas accès à cet élément. », « Mentionnez 20 collègues au plus. », « Ce participant ne fait plus partie du groupe. ». Le menu s'ouvre sur un `@` en début de texte ou après un espace ou un signe ; il se filtre sans tenir compte des accents ni de la casse, se parcourt avec les flèches, se valide avec `Entrée` et se ferme avec `Échap` ou sans résultat. Deux homonymes sont distingués par leurs équipes. Quand leurs équipes sont les mêmes, ou qu'ils n'en ont aucune, le libellé de leur rôle s'ajoute (Q74). La liste du menu s'intitule « Collègues » ; les lecteurs d'écran entendent « 1 collègue proposé » ou « {n} collègues proposés » (Q74). Une mention enregistrée s'affiche en gras dans le texte. Une note illisible est refusée avec « Saisissez une note. » (Q74). Dans une réponse à un groupe, la liste s'intitule « Participants » ; elle montre le nom et `@nom_utilisateur`, ou « sans nom d'utilisateur », et les lecteurs d'écran entendent « 1 participant proposé » ou « {n} participants proposés ». Plus de 20 mentions : « Mentionnez 20 participants au plus. ». Choisir un participant sans nom d'utilisateur retire les `@` placés juste devant son nom ; un `@` tapé ensuite devant ce nom : « Retirez le « @ » placé devant le nom mentionné. ». La mention s'affiche en gras dans la réponse (Q75).

La liste, le compteur de navigation et le fil ouverts se mettent à jour en direct : nouveaux messages, notes, statuts d'envoi, fichiers reçus, statut et priorité. Un nouveau message fait descendre le fil si l'utilisateur était en bas ; sinon le fil ne bouge pas et le bouton « Nouveaux messages ↓ » ramène au message le plus récent. Les lecteurs d'écran entendent « 1 nouveau message » ou « {n} nouveaux messages ». Quand la connexion temps réel manque depuis 3 secondes, un bandeau discret sous l'en-tête de toutes les pages indique « Connexion temps réel perdue. Reconnexion… », sans bloquer les actions ; la liste et le fil se rechargent alors toutes les 30 secondes, et le bandeau disparaît seul au retour de la connexion (Q49).

## 4. Tickets

### 4.1 Liste
Bouton « Nouveau ticket » pour créer un ticket sans conversation (Q20).

Vues : Mes tickets, Mes demandes (Q25), Mon équipe, Non affectés, et Tous pour l'administrateur.

Afficher :
- Numéro du ticket.
- Titre.
- Client associé si connu.
- Statut.
- Priorité.
- Équipe et agent responsables.
- Échéance, avec la mention « en retard » (Q23).
- Date de création et demandeur.

Filtres :
- Statut.
- Priorité.
- Équipe.
- Agent responsable.
- En retard (Q23).

« Mes tickets » : tickets dont l'utilisateur est responsable ; « Mes demandes » : tickets qu'il a créés ; « Mon équipe » : tickets de ses équipes ; « Non affectés » : tickets de ses équipes sans responsable. « Mes tickets » est la vue par défaut. Les filtres se combinent avec la vue et restent dans l'URL. La liste est triée par date de création, la plus récente en tête, 50 lignes par page ; sans responsable, la ligne affiche « Non affecté ». Listes vides : « Aucun ticket pour l'instant. », ou « Aucun ticket ne correspond à ces filtres. » avec « Effacer les filtres ». L'entrée « Tickets » de la navigation affiche le nombre de tickets ouverts dont l'utilisateur est responsable (Q53). Avant ces vues (story 4.6), la liste montre tous les tickets du périmètre, du plus récent au plus ancien, 50 par page, ou « Aucun ticket pour l'instant. » (Q55).

Les vues sont proposées à tout utilisateur qui voit les tickets, « Tous » seulement avec l'accès global ; aucune vue n'écarte les tickets résolus ou fermés, et « Non affectés » retient tous les statuts. URL : `vue` (`mes-tickets` par défaut, non écrite ; `mes-demandes`, `mon-equipe`, `non-affectes`, `tous`), `statut` (plusieurs valeurs séparées par des virgules), `priorite`, `equipe`, `agent_id`, `en_retard=1`. Le menu « Équipe » propose toutes les équipes par nom ; le menu « Agent » les membres de l'équipe choisie, sinon de toutes les équipes, désactivés compris ; changer d'équipe remet « Tous les agents ». Une valeur inconnue est ignorée sans erreur. « Effacer les filtres » garde la vue ; sans filtre, une vue vide affiche « Aucun ticket pour l'instant. ». La ligne affiche le client (sinon « — »), « En retard » en rouge à côté de l'échéance, la date de création au format court (date complète au survol) et le demandeur. Le compteur « Tickets » compte les tickets nouveaux, ouverts ou en attente dont l'utilisateur est responsable, zéro compris (Q59).

Sans accès global, la vue « Tout mon périmètre » (`vue=perimetre`) montre tous les tickets que l'utilisateur voit déjà (Q68) ; ouverte avec l'accès global, elle affiche « Tous » (Q78). `priorite` accepte plusieurs valeurs séparées par des virgules (Q69). Un agent hors de l'équipe choisie reste accepté, et proposé dans le menu « Agent », tant qu'il est responsable d'au moins un ticket visible de cette équipe, quel que soit son statut, ou d'une conversation ouverte visible de celle-ci ; sinon il est ignoré (Q79).

### 4.2 Création
Depuis une conversation, l'utilisateur sélectionne un ou plusieurs messages. Depuis la liste des tickets, il crée un ticket sans conversation (Q20). Il renseigne :
- Titre.
- Description.
- Client, si connu (proposé d'après l'auteur des messages sélectionnés s'il est lié à un client).
- Statut.
- Priorité.
- Échéance, facultative (Q23).
- Équipe : toutes les équipes sont proposées (Q25).
- Agent responsable, facultatif si l'équipe suffit ; seuls les membres de l'équipe choisie sont proposés (R16).
- Tags, si nécessaire. Un tag supprimé entre-temps refuse toute la création avec « Choisissez un tag de la liste. » (Q76).

Les messages sélectionnés sont associés au ticket. Depuis une conversation, des messages sélectionnés peuvent aussi être ajoutés à un ticket existant de la même conversation (Q18).

Titre (200 caractères au plus) et équipe sont obligatoires ; statut « Nouveau » et priorité « Normale » par défaut ; toute date d'échéance valide est acceptée. Depuis une conversation, l'équipe est proposée d'après la conversation et le client d'après les auteurs des messages choisis (Q50). Erreurs sous le champ : « Saisissez un titre. », « Choisissez une équipe. », « Cet agent n'appartient pas à l'équipe choisie. ». Après la création : « Ticket SAV-000124 créé. » ; après un ajout : « {n} messages ajoutés à SAV-000124. », ou « Ces messages sont déjà liés à ce ticket. » (Q51). Le client se cherche par son nom comme dans « Lier à un client », « Aucun » par défaut ; la première équipe de l'utilisateur est présélectionnée ; « Agent » propose « Personne en particulier » puis les membres actifs de l'équipe choisie ; autres erreurs : « Le titre ne doit pas dépasser 200 caractères. », « La description ne doit pas dépasser 10 000 caractères. », « Choisissez un statut de la liste. », « Choisissez une priorité de la liste. », « Saisissez une date valide. », « Choisissez un client de la liste. » (Q55).

Depuis des messages, le dialogue « Nouveau ticket » affiche en tête « Messages liés ({n}) » (auteur, date, début du texte), titre et description vides ; l'équipe de la conversation est présélectionnée, sinon la première équipe de l'utilisateur ; le client est proposé quand chaque message entrant choisi a un auteur lié à exactement une fiche, la même pour tous. Après la création, l'utilisateur reste dans la conversation. Le dialogue « Ajouter à un ticket existant » affiche « {n} messages à ajouter. Seuls les tickets de cette conversation sont proposés. », un choix par ticket (numéro, statut, titre, le plus récent présélectionné), « Annuler » et « Ajouter » ; la confirmation compte les messages réellement ajoutés (« 1 message ajouté à SAV-000124. ») (Q56).

### 4.3 Détail
Afficher les informations du ticket, les messages associés, son historique, son statut, sa priorité, son échéance, son demandeur et ses responsables, ainsi que le fil de commentaires internes avec un champ pour en ajouter (Q24).

Pour un intervenant, les messages associés sont visibles en lecture seule, sans lien vers la conversation (Q21). Un ticket sans conversation l'indique (Q20).

Le lien « Voir dans la conversation » n'apparaît qu'à qui voit la conversation, et le rappel d'un message cité seulement si ce message est visible (Q53). L'échéance s'affiche en date complète (« 12 déc. 2026 ») avec « En retard » le cas échéant. Les commentaires s'affichent du plus ancien au plus récent ; erreurs sous le champ : « Saisissez un commentaire. », « Le commentaire ne doit pas dépasser 4 096 caractères. ». L'historique s'affiche du plus récent au plus ancien : auteur, phrase en français (« a changé le statut de Nouveau à Ouvert »), date (Q52). Un ticket sans conversation affiche « Ticket sans conversation » ; valeurs vides : « Aucune description. », « Non affecté », « — » (Q55). « Messages liés ({n}) » montre les messages liés que l'utilisateur voit, du plus ancien au plus récent (auteur, date, texte, pièces jointes), sinon « Aucun message lié. » (Q56). « Modifier » (en-tête, avec la permission) ouvre « Modifier le ticket » : Titre, Description, Priorité, Échéance, Client (sous le titre : « Le statut, l'équipe et le responsable ne se changent pas ici. »), « Annuler » et « Enregistrer », puis « Ticket enregistré. » ; sans changement, rien n'est écrit. Pour qui peut changer le statut, un menu « Statut » remplace la pastille dans « Détails » et enregistre aussitôt : « Statut mis à jour. ». « En retard » s'affiche en rouge à côté de l'échéance. La section « Historique », sous les messages liés, montre les 200 dernières actions (« a modifié le titre et la priorité », « a changé l'échéance », « a ajouté 1 message », « a affecté le ticket à Support · Hery R. »), sinon « Aucune action enregistrée. » (Q57). La section « Commentaires internes » (« Jamais envoyés au client. »), entre les messages liés et « Historique », montre tous les commentaires sur fond jaune (auteur en gras, date courte avec la date complète au survol, texte brut avec ses retours à la ligne), sinon « Aucun commentaire. » ; pour qui peut commenter, un champ jaune « Ajouter un commentaire » (« Commentaire visible uniquement par l'équipe. Il ne sera jamais envoyé sur Telegram. », aide « Ctrl + Entrée pour ajouter ») et le bouton « Ajouter le commentaire », sans « Joindre » ; après l'ajout, le champ se vide sans message de confirmation ; un fichier est refusé avec « Un commentaire ne peut pas porter de fichier. » (Q58). Le rappel d'un message cité s'affiche au-dessus du message lié (auteur, début du texte) si l'utilisateur voit le message cité ; sinon il est omis sans indication. Qui voit le ticket sans voir sa conversation lit sous les messages liés : « Vous voyez uniquement les messages liés à ce ticket, pas le reste de la conversation. » (Q60).

« Affecter », « Réaffecter » et « M'affecter » suivent les règles des conversations ; le responsable peut être tout membre actif de l'équipe. Textes : « Ticket {numéro} affecté à {agent ou équipe}. », « Ce ticket est déjà affecté à {nom}. » ; historique : « a réaffecté le ticket de {ancien} à {nouveau} » (Q61). Les boutons sont dans l'en-tête, avant « Modifier ». Avec un responsable en place, le bouton dit « Réaffecter » et le dialogue « Réaffecter le ticket » ; sinon « Affecter » et « Affecter le ticket ». Responsable qui ne peut plus être choisi : « {nom} ne peut plus recevoir ce ticket. ». Sans ancien responsable, l'historique garde « a affecté le ticket à {équipe} · {agent} » (Q71). La liste et le détail se mettent à jour en direct sans perdre une saisie ; un élément ouvert devenu inaccessible ramène à la liste avec « Cet élément n'est plus accessible. » (Q63). Ce retour n'a lieu qu'au rechargement en direct ou de secours ; la liste des conversations garde ses filtres et sa page. Un dialogue ouvert garde ses valeurs. Le compteur « Tickets » suit en direct sur les écrans de tickets et de conversations (Q73). Dans un commentaire, `@` propose les collègues qui voient le ticket (Q64). Mêmes menu, refus et affichage que dans une note (Q74).

## 5. Clients et participants

Les fiches clients et participants sont visibles par tout utilisateur connecté. Les conversations et tickets liés affichés sur ces fiches restent filtrés selon le périmètre de l'utilisateur (R17, Q04).

### 5.1 Fiche client
Afficher :
- Nom du client.
- Informations de contact disponibles et saisies dans l'application.
- Identités Telegram associées.
- Conversations et tickets liés.
- Tags internes et historique de la fiche : ses 50 dernières actions, les plus récentes d'abord (Q66, Q76).

Ne pas supposer qu'un participant Telegram correspond automatiquement à un client identifié.

Nom obligatoire ; e-mail, téléphone et notes facultatifs. La liste `/clients` est triée par nom, 50 par page, avec un filtre « Nom ». « Lier à un client » (panneau de contexte d'une conversation privée ou fiche participant) cherche une fiche par son nom ou en crée une ; « Délier » retire un lien depuis la fiche client. Les conversations liées sont celles où une identité liée a écrit. Aucune fiche n'est supprimée en V1 (Q50). Liste triée par nom sans tenir compte de la casse, filtre `?nom=` dans l'URL, « Aucun client enregistré. » ou « Aucun client ne correspond à ce nom. » ; le dialogue « Lier à un client » montre au plus 20 fiches triées par nom et « Créer un client » pré-remplit le nom ; conversations liées triées par dernier message, 50 au plus, « Aucune conversation dans votre périmètre. » ou « Votre rôle n'a pas accès aux conversations. » ; textes « Client créé. », « Client enregistré. », « Identité liée. », « Identité déliée. » (Q54). « Tickets liés » : tickets du périmètre dont la fiche est le client, les plus récents d'abord, 50 au plus, ou « Aucun ticket dans votre périmètre. » (Q55).

### 5.2 Participant Telegram
Afficher :
- Identifiant Telegram numérique.
- Nom.
- Prénom et nom de famille si disponibles.
- Nom d'utilisateur si disponible.
- Groupes connus dans lesquels il est intervenu.
- Conversations associées.
- Fiches clients liées (Q50) ; sans fiche : « Non lié ». Groupes connus triés par titre, un groupe quitté marqué « Parti » (Q54).
- Tags internes et historique : les 50 dernières actions dont la fiche participant est le sujet, les plus récentes d'abord ; la liaison d'identité figure sur la fiche client (Q66, Q76).

## 6. Équipes et utilisateurs
L'administrateur peut :
- Créer et modifier une équipe.
- Ajouter ou retirer des membres.
- Créer, modifier et désactiver un compte.
- Attribuer un rôle : administrateur, superviseur, agent relation client, intervenant (Q21) ou observateur.
- Générer un nouveau mot de passe pour un utilisateur. Le mot de passe généré est affiché une seule fois (Q05).

Le bouton « Désactiver » n'apparaît pas sur la ligne de l'administrateur connecté. Une action qui laisserait l'application sans administrateur actif est refusée, avec un message sous le champ (Q33) :
- « Vous ne pouvez pas désactiver votre propre compte. »
- « Vous ne pouvez pas retirer votre propre rôle d'administrateur. »
- « Impossible : l'application doit garder au moins un administrateur actif. »

Le détail des permissions doit correspondre à la matrice de R17.

## 7. Configuration Telegram
L'administrateur peut :
- Ajouter un bot.
- Modifier son nom d'affichage.
- Enregistrer ou remplacer son token.
- Choisir son équipe par défaut (R26).
- Vérifier la connexion.
- Voir l'état de configuration.

Le token enregistré ne doit pas être réaffiché en clair.

## 8. Tags
Écran simple permettant de créer, modifier et utiliser les tags internes. Les tags peuvent être appliqués aux clients, participants, conversations et tickets. Les administrateurs et superviseurs gèrent les tags ; les agents appliquent les tags existants (Q15).

L'écran montre chaque tag et son nombre d'utilisations. Supprimer demande une confirmation. Erreurs : « Saisissez un nom. », « Le nom ne doit pas dépasser 50 caractères. », « Ce tag existe déjà. ». Ni couleur ni filtre par tag en V1 (Q66). Le nombre d'utilisations couvre toute l'entreprise ; états vides « Aucun tag. » et « Aucun autre tag. » (Q76).

## 9. Réponses prédéfinies
Écran permettant aux administrateurs et superviseurs de créer, modifier et supprimer les textes réutilisables, partagés par toute l'entreprise (Q14). Dans une conversation, choisir une réponse doit remplir le champ de rédaction sans envoyer le message.

Le texte s'insère au curseur sans effacer la saisie. Le menu, dans l'onglet « Répondre sur Telegram » seulement, est trié par titre et filtré sur le titre et le texte ; vide : « Aucune réponse prédéfinie. » (Q67). Le filtre ignore la casse et les accents ; aucun espace n'est ajouté autour du texte ; le dernier auteur n'est pas affiché ; un `@` inséré n'ouvre pas le menu des participants ; une mention à laquelle le texte inséré colle un mot part en texte simple ; messages « Réponse insérée : relisez puis envoyez. », « Réponse créée. », « Réponse enregistrée. », « Réponse supprimée. » (Q77).

## 10. Notifications
Une zone de notifications affiche les événements internes concernant l'utilisateur. Chaque notification permet d'ouvrir l'élément associé.

La cloche montre les 10 dernières, non lues en gras avec un point cyan, et « Tout marquer comme lu » ; `/notifications` les montre toutes, 50 par page. Ouvrir une notification la marque comme lue. Textes : « Aucune notification. », « Cet élément n'est plus accessible. » (Q62).

« Notifications » ouvre la cloche depuis la navigation ; « Voir toutes les notifications » mène à la page. Phrases : « {auteur} vous a affecté le ticket {numéro} », « {auteur} vous a retiré le ticket {numéro} », « {auteur} a changé le statut du ticket {numéro} de {ancien} à {nouveau} », et les mêmes affectation et retrait pour « la conversation {nom} ». Dessous : titre du ticket ou sujet du groupe, et date. Une notification dont l'élément n'est plus accessible ne s'ouvre pas ; « Tout marquer comme lu » la marque lue. Si l'accès est perdu entre l'affichage et le clic, elle est marquée lue et la page des notifications s'affiche (Q72). Mention : « {auteur} vous mentionne dans une note de la conversation {nom} » et « {auteur} vous mentionne dans un commentaire du ticket {numéro} » (Q74).

## 11. Historique
Les actions importantes sont consultables depuis le ticket ou l'élément concerné, selon les droits de l'utilisateur.

Le panneau de contexte d'une conversation (Q61) et les fiches client et participant (Q66) affichent leurs 50 dernières actions, les plus récentes d'abord. La fiche participant ne montre pas la liaison d'identité, qui figure sur la fiche client (Q76).

## 12. Charge de l'équipe (Q22)
Réservé aux superviseurs (leurs équipes) et aux administrateurs (toutes les équipes). Choix de l'équipe, puis une ligne par membre :
- Conversations ouvertes affectées (sans objet pour un intervenant).
- Tickets nouveaux, ouverts et en attente.
- Dont priorité haute ou urgente.
- Dont en retard (Q23).
- Une barre de charge.

Chaque nombre ouvre la liste des tickets filtrée. Sous le tableau, les tickets non affectés de l'équipe, avec une action pour les affecter à un membre.

Une ligne compte les seuls éléments de l'équipe choisie. Un compte désactivé (« Compte désactivé ») ou retiré (« Ancien membre ») reste affiché tant qu'il garde des éléments en cours. Tickets non affectés : en cours, dans l'ordre de « Mes tâches », 50 au plus. Superviseur sans équipe : « Vous n'êtes membre d'aucune équipe. » (Q69).

Colonnes : « Membre », « Conversations », « Nouveaux », « Ouverts », « En attente », « Haute / urgente », « En retard », « Charge ». Chaque nombre est un lien, zéro compris ; la barre est suivie du total des tickets en cours du membre, lui aussi un lien. « Conversations » affiche « — » pour qui ne peut pas répondre, même s'il garde des conversations d'un ancien rôle. Un compte désactivé porte « Compte désactivé », même s'il n'est plus membre ; un compte actif retiré de l'équipe porte « Ancien membre ». La carte « Tickets non affectés · {équipe} » montre leur total et « Tout voir ». Choisir un membre dans « Affecter à… » affecte aussitôt, sans confirmation ; un ticket qui a reçu un responsable entre-temps est refusé avec « Ce ticket est déjà affecté à {nom}. », même si c'est le membre choisi ; « Affecter » et « Réaffecter » sur la page du ticket ne changent pas. Vides : « Aucun membre dans cette équipe. », « Tous les tickets de l'équipe sont affectés. », et, pour l'accès global sans aucune équipe créée, « Aucune équipe pour l'instant. ». Une équipe inconnue, illisible ou non permise dans l'adresse est introuvable ; si l'équipe affichée sort du périmètre pendant que l'écran est ouvert, retour à `/charge` avec « Cet élément n'est plus accessible. » (Q79).

## Parcours principaux

### P01 — Traiter un message privé
1. Un utilisateur Telegram envoie un message au bot.
2. Le message apparaît dans la boîte de conversations, dans l'équipe par défaut du bot (R26), ou dans la conversation existante qui se rouvre si elle était fermée (R25).
3. Un agent ouvre la conversation.
4. Il rédige une réponse.
5. Le bot envoie la réponse.
6. Le tableau de bord conserve l'agent auteur et le résultat d'envoi.

### P02 — Traiter un message de groupe
1. Le bot reçoit un message accessible dans un groupe où il est présent.
2. Le message apparaît dans la conversation du groupe.
3. Un agent autorisé ouvre la conversation.
4. Il peut répondre dans le groupe ou ajouter une note interne.
5. Une note interne ne part jamais vers Telegram.

### P03 — Créer un ticket
1. L'agent ouvre une conversation.
2. Il sélectionne un ou plusieurs messages.
3. Il choisit « Créer un ticket ».
4. Il renseigne les informations demandées.
5. Le ticket est créé et les messages sélectionnés lui sont associés.

### P04 — Transférer une conversation
1. Un utilisateur autorisé ouvre une conversation.
2. Il choisit une équipe et éventuellement un agent.
3. Le système vérifie que l'agent appartient à l'équipe.
4. L'affectation est enregistrée et historisée.
5. Les utilisateurs concernés reçoivent une notification interne si applicable.

### P05 — Plusieurs demandes dans un groupe actif (Q18, Q19)
1. Dans un groupe, plusieurs clients écrivent des demandes différentes.
2. L'agent sélectionne les messages d'une demande et crée un ticket ; il recommence pour chaque demande.
3. Une relance ultérieure est ajoutée au ticket existant au lieu d'en créer un nouveau.
4. Les pastilles sous les messages montrent ce qui est déjà pris en charge.

### P06 — Confier un suivi à un manager (Q20, Q25)
1. Un agent relation client crée un ticket, depuis une conversation ou sans conversation.
2. Il choisit l'équipe du manager (par exemple Direction) et, si besoin, le manager comme responsable.
3. Le responsable est notifié.
4. L'agent suit le ticket dans « Mes demandes » et reçoit une notification à chaque changement de statut.

### P07 — Mission d'un intervenant (Q21, Q24)
1. Un superviseur crée un ticket sans conversation, ou affecte un ticket existant à un intervenant.
2. L'intervenant le voit dans « Mes tâches », avec son échéance.
3. Il consulte les messages liés, commente son avancement et change le statut.
4. Le demandeur et l'équipe voient le commentaire et le nouveau statut.

### P08 — Répartir la charge (Q22)
1. Un superviseur ouvre « Charge de l'équipe ».
2. Il repère un membre surchargé ou des tickets en retard.
3. Il affecte un ticket non affecté à un membre moins chargé, ou réaffecte un ticket.
4. L'affectation est historisée et le nouveau responsable est notifié.
