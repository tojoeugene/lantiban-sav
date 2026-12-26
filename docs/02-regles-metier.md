# 02 — Règles métier

Ces règles sont obligatoires. Elles précisent le comportement attendu sans ajouter de fonctionnalités.

## R01 — Une seule entreprise
Une installation correspond à une seule entreprise. Il n'y a pas de séparation entre plusieurs entreprises clientes.

## R02 — Comptes des agents
Chaque agent utilise son compte dans l'application web. Aucun compte Telegram personnel n'est requis pour travailler.

## R03 — Identité publique des réponses
Les réponses envoyées avec la Bot API apparaissent sur Telegram comme provenant du bot. Le nom de l'agent reste enregistré dans l'application. Ne pas présenter l'agent comme expéditeur Telegram.

Une signature textuelle peut être saisie dans le contenu par l'agent, mais aucune signature automatique n'est imposée par défaut.

## R04 — Accès aux messages de groupe
Le bot doit être membre du groupe. Pour recevoir les messages ordinaires, sa confidentialité doit être désactivée dans BotFather ou il doit être administrateur du groupe. La réception dépend toujours des événements et limites réellement exposés par Telegram.

Ne jamais promettre que le bot reçoit absolument tous les événements ou messages possibles.

## R05 — Limites des messages privés
Un bot ne peut pas démarrer de lui-même une conversation privée avec un utilisateur qui ne l'a jamais démarré. L'utilisateur doit d'abord ouvrir la conversation avec le bot ou interagir avec lui selon les règles Telegram.

## R06 — Pas d'historique ancien automatique
L'application ne récupère pas automatiquement l'intégralité des anciens messages Telegram. Elle traite les mises à jour reçues à partir de sa mise en service.

## R07 — Une conversation par discussion Telegram
Une conversation représente une discussion privée ou un groupe. Pour un groupe avec sujets/topics, chaque sujet doit être distingué par son identifiant de sujet. Ne pas créer un ticket à chaque nouveau message.

Les canaux Telegram (`channel`) sont hors V1 : les updates `channel_post` et `edited_channel_post` sont enregistrés bruts (R22) avec le statut `ignored`, et aucune conversation n'est créée (Q11).

Un message appartient à un sujet seulement si le groupe est à sujets et que Telegram le marque comme message de sujet ; sinon il va dans la conversation du groupe sans sujet, comme les messages du sujet « Général ». Le nom du sujet est conservé avec sa conversation quand Telegram le fournit (Q36, Q39).

Les messages de service (arrivées et départs de membres, titre, épinglage, création ou renommage de sujet, migration, concours, paiements…, liste fermée tenue dans le code et complétée quand Telegram ajoute un champ) ne créent jamais de message dans la conversation et ne changent ni les non-lus ni son statut ; un message qui porte du texte reste un message. Un groupe migré en supergroupe donne un nouveau chat et une nouvelle conversation, sans rapprochement (Q34, Q39).

## R08 — Identité des participants
L'identifiant numérique Telegram est la référence stable d'un participant. Le nom et le nom d'utilisateur peuvent changer et doivent être actualisables ; la langue est conservée quand Telegram ne la fournit pas (Q39).

Un participant Telegram et un client sont deux notions distinctes. Un client peut être relié à plusieurs identités Telegram. Un participant peut intervenir dans plusieurs groupes.

Un participant qui écrit dans un groupe est enregistré comme membre de ce chat. Les arrivées et départs signalés par Telegram, et la présence du bot (quitté, exclu, ré-ajouté), mettent à jour les membres du chat avec leur statut et leurs dates, sans toucher à la conversation (Q34, Q39).

## R09 — Différence entre message public et note interne
Un message entrant vient de Telegram. Une réponse sortante est destinée à Telegram. Une note interne reste dans l'application. Ces trois types doivent être clairement différenciés en base et dans l'interface.

Une note interne ne doit jamais être placée dans la file d'envoi Telegram. Elle n'a ni statut d'envoi ni identifiant de message Telegram. Dans le composeur, chaque onglet (réponse, note) garde son propre texte : passer d'un onglet à l'autre ne transporte jamais le texte saisi (Q46).

## R10 — Confirmation d'envoi
Un message sortant est d'abord en attente. Il devient envoyé uniquement après une réponse positive de Telegram. En cas d'erreur, il reste identifié comme échoué et son erreur est conservée.

Un message n'est jamais envoyé deux fois automatiquement. Si l'application ne sait pas si un envoi interrompu a atteint Telegram, le message passe en échec avec « Envoi incertain : vérifiez dans Telegram avant de réessayer », et l'agent décide de le relancer (Q27).

« Réessayer » remet le même message en attente, sans changer son texte ni son auteur ; tout utilisateur qui peut répondre dans la conversation peut relancer. Un refus de Telegram s'affiche en français (« Le bot ne peut plus écrire dans cette discussion. », « Discussion introuvable sur Telegram. », sinon « Telegram a refusé l'envoi : » et la description de Telegram), la description d'origine restant conservée. Une réponse vide ou de plus de 4 096 caractères est refusée avant enregistrement (Q41).

Une erreur temporaire (erreur 5xx de Telegram, ou connexion à Telegram impossible à établir) est réessayée 3 fois au plus ; ensuite la réponse passe en échec avec « Telegram ne répond pas. Réessayez plus tard. ». Toute autre erreur sans réponse de Telegram (délai de réponse dépassé, connexion coupée) rend l'issue inconnue : « Envoi incertain », sans nouvel appel. Une limitation (429) ne compte pas comme une tentative et retient tous les envois du bot pendant `retry_after` (Q45).

Après la restauration d'une sauvegarde, une réponse qui y était encore en attente passe en échec « Envoi incertain » au lieu de repartir (Q81).

## R11 — Pas de doublons
Chaque mise à jour Telegram est traitée de manière idempotente : le même identifiant de mise à jour pour un même bot ne doit pas créer plusieurs fois le même traitement.

## R12 — Erreurs et limites Telegram
Les erreurs temporaires et les limites de débit Telegram doivent être traitées sans perdre le message. Respecter le délai `retry_after` fourni par Telegram lorsqu'il est présent. Éviter les répétitions infinies.

## R13 — Messages modifiés
Lorsqu'une mise à jour Telegram signale une modification prise en charge, mettre à jour le message concerné et conserver la date de modification. Ne pas créer un nouveau message à la place.

La modification remplace seulement le contenu (nouveau texte ou nouvelle légende) et la date de modification ; elle ne change ni le type, ni les pièces jointes, ni la date d'origine du message, ni les non-lus, ni le statut de la conversation. Une modification plus ancienne que celle déjà enregistrée ne change rien ; une modification de même date est appliquée (Q40). Un message modifié dont l'original est inconnu est enregistré comme un message entrant, avec sa date d'origine et sa date de modification (Q35, Q40).

## R14 — Réponse à un message
Lorsqu'un message répond à un autre message, conserver le lien vers le message d'origine si celui-ci est connu.

Un agent peut répondre à un message de la conversation qui porte un identifiant Telegram (message entrant ou réponse envoyée). Si Telegram ne trouve plus ce message, la réponse part sans citation et le lien reste enregistré (Q41).

## R15 — Statuts des tickets
Les seuls statuts de ticket de la V1 sont : nouveau, ouvert, en attente, résolu et fermé.

Les seules priorités de ticket de la V1 sont : basse, normale, haute et urgente.

Ne pas inventer d'autres statuts ou priorités.

Un ticket peut porter une **échéance** facultative. « En retard » n'est pas un statut : c'est un état calculé, vrai quand l'échéance est passée et que le statut n'est ni résolu ni fermé (Q23). L'échéance est passée à partir de 00:00 le lendemain, dans le fuseau d'affichage (R20, Q29).

Toute transition entre les cinq statuts est permise. Passer à « Résolu » renseigne la date de résolution, passer à « Fermé » la date de fermeture ; revenir à « Nouveau », « Ouvert » ou « En attente » efface les deux. Une valeur déjà en place ne change rien et n'entre pas à l'historique (Q52). Passer à « Résolu » efface aussi la date de fermeture ; passer à « Fermé » garde la date de résolution, vide si le ticket n'a jamais été résolu (Q57).

## R16 — Affectation
Une conversation et un ticket peuvent être affectés à une équipe et à un agent. L'agent affecté doit appartenir à l'équipe choisie. Si cette règle ne peut pas être respectée, l'enregistrement est refusé avec une explication.

À la création d'un ticket, toutes les équipes sont proposées, même celles dont le créateur n'est pas membre : un agent peut ainsi confier un suivi à l'équipe d'un manager ou d'un administrateur (Q25). Après la création, réaffecter reste soumis à R17.

Confier un élément sans responsable à un collègue demande le même droit que le réaffecter. Un superviseur doit être membre de l'équipe actuelle et de l'équipe choisie. « M'affecter » garde l'équipe de l'élément et demande d'en être membre ; si un collègue l'a pris entre-temps, la demande est refusée. L'agent d'une conversation doit avoir la permission de répondre. Une affectation ne change ni statut, ni priorité, ni échéance, ni non-lus, et ne se transmet pas entre une conversation et ses tickets. L'équipe par défaut posée à la réception (R26) n'est pas une affectation historisée (Q61). Une conversation vue parce qu'elle est affectée à l'utilisateur, mais dont l'équipe actuelle n'est pas la sienne, ne lui donne pas le droit de la réaffecter. Un responsable désactivé ou retiré de l'équipe reste en place tant que personne ne choisit une autre affectation (Q70). Ces règles valent pour un ticket ; le voir comme demandeur ou responsable ne donne pas le droit de le réaffecter (Q71).

## R17 — Droits d'accès
Les droits sont contrôlés côté serveur pour chaque lecture et chaque modification. Masquer un bouton dans Vue ne constitue pas une protection.

Les limites de visibilité par rôle et par équipe doivent être appliquées de façon cohérente aux conversations, tickets, pièces jointes, notifications et canaux temps réel. S'abonner au canal d'une conversation demande de pouvoir la voir ; au canal des conversations d'une équipe, l'accès global ou la permission de voir les conversations et l'appartenance à l'équipe ; au canal personnel, d'en être le titulaire. Un compte désactivé et l'intervenant sont toujours refusés (Q21, Q49).

**Exception (Q04) :** les fiches clients et les participants Telegram sont communs à toute l'entreprise et visibles par tout utilisateur connecté. Les conversations et tickets qui leur sont liés restent filtrés selon le périmètre.

**Messages liés (Q21, Q53) :** tout utilisateur qui voit un ticket lit ses messages liés et leurs pièces jointes, même sans voir leur conversation ; le lien vers la conversation et le rappel d'un message cité non lié n'apparaissent qu'à qui peut les voir. Un message lié n'ouvre rien d'autre : ni fil, ni liste, ni compteur, ni canal, ni les autres messages de la conversation ; jamais une note interne. L'accès est recalculé à chaque requête et cesse quand le ticket sort du périmètre. Le canal personnel de l'agent affecté à une conversation n'en reçoit les signaux que s'il peut encore la voir (Q60). Après une réaffectation, l'ancien responsable garde l'accès au ticket s'il est membre de la nouvelle équipe, demandeur, ou s'il a l'accès global ; la nouvelle équipe y accède aussitôt, sans accès à la conversation (Q71).

**Notifications (Q62) :** seul un compte actif qui voit l'élément est notifié, jamais l'auteur de l'action. L'accès est recalculé à l'affichage : un élément sorti du périmètre ne montre plus ni lien, ni numéro, ni nom. Chacun ne lit, n'ouvre et ne marque que ses propres notifications, sans permission particulière ; celle d'un autre est introuvable (Q72).

**Canal des tickets (Q63) :** `team.{id}.tickets` demande l'accès global aux tickets, ou la permission de les voir et l'appartenance à l'équipe, intervenant compris. Rien d'un ticket ne part sur le canal de sa conversation. À une réaffectation, l'ancienne équipe et l'ancien responsable reçoivent un dernier signal, sans contenu. L'ancien responsable ne le reçoit que si son compte est actif et si son rôle permet encore de voir ce type d'élément (Q73).

**Périmètre (Q03, Q25) :** un élément est dans le périmètre d'un utilisateur si son équipe fait partie des équipes de l'utilisateur, ou s'il est affecté à cet utilisateur. Un ticket est aussi dans le périmètre de son **demandeur** (l'utilisateur qui l'a créé), pour qu'il puisse le suivre et le commenter.

**Liste des tickets (Q53, Q59) :** chaque vue, chaque filtre, chaque page et le compteur de navigation restent dans le périmètre ; un filtre « Équipe » ou « Agent » n'élargit jamais ce que l'utilisateur voit. La vue « Tous » demande l'accès global aux tickets : demandée par l'URL sans cette permission, elle laisse place à la vue par défaut.

**Matrice des droits (Q03, Q21) :**

| Action | Admin | Superviseur | Agent relation client | Intervenant | Observateur |
|---|---|---|---|---|---|
| Voir conversations et notes internes | Tout | Son périmètre | Son périmètre | Non | Son périmètre (lecture seule) |
| Voir tickets, messages liés, commentaires, pièces jointes et historique | Tout | Son périmètre | Son périmètre | Son périmètre ; des conversations, seulement les messages liés à ses tickets | Son périmètre (lecture seule) |
| Voir clients et participants Telegram | Tout | Tout | Tout | Tout (lecture seule) | Tout (lecture seule) |
| Répondre sur Telegram | Oui | Périmètre | Périmètre | Non | Non |
| Ajouter une note interne | Oui | Périmètre | Périmètre | Non | Non |
| Créer un ticket, avec ou sans conversation, pour n'importe quelle équipe (Q20, Q25) | Oui | Oui (depuis une conversation : périmètre) | Oui (depuis une conversation : périmètre) | Non | Non |
| Modifier un ticket : titre, description, priorité, échéance, tags | Oui | Périmètre | Périmètre | Non | Non |
| Changer le statut d'un ticket | Oui | Périmètre | Périmètre | Périmètre | Non |
| Commenter un ticket (Q24) | Oui | Périmètre | Périmètre | Périmètre | Non |
| Ajouter des messages à un ticket existant (Q18) | Oui | Périmètre | Périmètre | Non | Non |
| Changer le statut ou la priorité d'une conversation | Oui | Périmètre | Périmètre | Non | Non |
| S'affecter une conversation non affectée | Oui | Périmètre | Périmètre | Non | Non |
| S'affecter un ticket non affecté | Oui | Périmètre | Son équipe | Son équipe | Non |
| Réaffecter un élément déjà affecté | Oui | Dans ses équipes | Non | Non | Non |
| Appliquer des tags | Oui | Périmètre | Périmètre | Non | Non |
| Gérer les tags et réponses prédéfinies | Oui | Oui | Non (utilise) | Non | Non |
| Créer un client ou lier une identité Telegram | Oui | Oui | Oui | Non | Non |
| Voir la charge de l'équipe (Q22) | Toutes les équipes | Ses équipes | Non | Non | Non |
| Gérer utilisateurs, équipes, rôles, bots | Oui | Non | Non | Non | Non |

Le rôle technique de l'agent relation client reste `agent` ; celui de l'intervenant est `intervenant` (Q21).

**Mise en œuvre :** les droits sont décrits par une liste unique de permissions et une seule table de correspondance rôle → permissions, centralisée dans le code. Les policies vérifient des permissions, jamais un nom de rôle. Ajouter un rôle ou changer un droit ne doit demander la modification que de cette table. Chaque ligne de la matrice est couverte par des tests.

## R18 — Mentions
Les mentions internes identifient un compte de l'application. Les mentions Telegram identifient un utilisateur Telegram. Ne pas confondre les deux.

Pour une mention Telegram, utiliser les entités et les positions de texte conformes au format Telegram. Ne pas construire les offsets à partir d'une simple estimation visuelle.

Mention interne : seuls les comptes actifs qui voient l'élément sont acceptés ; une mention ne donne aucun accès ; 20 au plus par texte (Q64). Le serveur refuse d'abord un compte non mentionnable, puis garde comme texte simple une mention dont le texte ne correspond plus à `@{nom actuel}` ou touche une lettre ou un chiffre (Q74). Mention Telegram : dans un groupe seulement, un membre présent et non bot ; `@nom_utilisateur` fourni par Telegram, sinon une entité `text_mention` portant son identifiant ; positions en unités UTF-16 calculées par le serveur sur le texte envoyé (Q65). Le nom inséré sans nom d'utilisateur ne contient jamais `@`, pour ne pas désigner un autre compte, et un `@` placé devant lui refuse la réponse (Q75) ; un participant non mentionnable refuse la réponse avant tout enregistrement, puis un texte modifié part en texte simple (Q75).

## R19 — Pièces jointes privées
Les fichiers ne sont pas exposés par une URL publique permanente. Le téléchargement doit passer par une vérification des droits de l'utilisateur.

Les images JPEG, PNG, WebP et GIF s'affichent en aperçu dans le fil, servies par la même route contrôlée ; les autres fichiers s'affichent en carte avec « Télécharger » (Q42).

Seul un utilisateur qui voit le message (permission et périmètre, R17) télécharge le fichier ou son aperçu ; pour tout autre, comme pour un fichier non récupéré, la réponse est « introuvable ». Le fichier téléchargé porte son nom d'origine nettoyé et n'est jamais interprété par le navigateur ; seul un contenu reconnu comme image JPEG, PNG, WebP ou GIF s'affiche en ligne (Q47). Le fichier d'un message lié à un ticket visible suit cette règle ; un autre fichier du même envoi groupé, non lié, reste introuvable (Q60).

## R20 — Dates
Les dates sont enregistrées en UTC et affichées dans le fuseau horaire configuré pour l'application. La date Telegram d'origine est conservée.

Le fuseau d'affichage est réglé par `APP_DISPLAY_TIMEZONE`. Valeur retenue : `Indian/Antananarivo` (Q16). L'interface est en français uniquement.

Formats courts, jours comptés dans le fuseau d'affichage : le jour même, l'heure (« 13:00 ») ; la veille, « Hier » ; de 2 à 6 jours calendaires avant, le jour de la semaine abrégé (« Jeu. ») ; plus ancien, le jour et le mois abrégé (« 12 déc. »), sans l'année. La date complète s'affiche au survol (Q30).

## R21 — Historique
Les actions importantes conservent l'utilisateur responsable et la date. L'historique ne doit pas être modifiable par un agent ordinaire.

## R22 — Conservation des données Telegram brutes
Conserver le contenu brut des mises à jour reçues afin de pouvoir diagnostiquer un problème de traitement. Ces données ne doivent pas être affichées sans nécessité dans l'interface agent et ne doivent jamais exposer les secrets du bot.

## R23 — Plusieurs bots
Le système peut enregistrer plusieurs bots. Chaque conversation et chaque mise à jour doit être rattachée au bot concerné. Les messages ne doivent pas être mélangés entre bots.

## R24 — Suppression de messages
La Bot API ne fournit pas un flux général permettant de détecter toutes les suppressions de messages. Ne pas promettre ni simuler une synchronisation complète des suppressions.

## R25 — Statut et priorité des conversations
Les seuls statuts de conversation de la V1 sont : ouverte et fermée. Les seules priorités sont : basse, normale, haute et urgente. Une nouvelle conversation est ouverte, de priorité normale.

Une conversation fermée se rouvre automatiquement à la réception d'un nouveau message entrant. Tout utilisateur qui peut répondre dans la conversation peut la fermer, la rouvrir ou changer sa priorité (Q01). Une réponse ou une note dans une conversation fermée ne la rouvre pas (Q41).

Fermer, rouvrir ou changer la priorité demande une valeur précise ; une valeur déjà en place ne change rien et n'entre pas à l'historique. Deux demandes simultanées passent l'une après l'autre : la dernière l'emporte, chacune inscrite avec la valeur qu'elle remplace. Fermer ne touche ni les non-lus, ni l'affectation, ni les réponses en attente ou en échec. La réouverture automatique par un message entrant n'entre pas à l'historique en V1 (Q46).

## R26 — Équipe par défaut d'un bot
Chaque bot a une équipe par défaut. Une nouvelle conversation reçue par ce bot est rattachée à cette équipe, sans agent affecté. Elle est alors comptée comme « non affectée » (Q02).

## R27 — Compteur de messages non lus
Le compteur de non lus est porté par la conversation et commun à tous les utilisateurs. Il augmente à chaque message entrant et revient à zéro lorsqu'un utilisateur autorisé ouvre la conversation ou y répond (Q12). Tout utilisateur qui peut voir la conversation compte, observateur compris ; une note ne change pas le compteur (Q41, Q43). Un rechargement en direct du fil déjà ouvert n'est pas une ouverture et ne remet pas le compteur à zéro (Q49).

## R28 — Numéro de ticket
Le numéro de ticket est séquentiel, préfixé et jamais remis à zéro : `<préfixe>-<numéro sur 6 chiffres>`, par exemple `SAV-000123`. Le préfixe est réglé par `TICKET_NUMBER_PREFIX`, `SAV` par défaut. Deux tickets ne peuvent pas recevoir le même numéro, même s'ils sont créés en même temps (Q13). Un numéro pris par une création annulée n'est jamais réutilisé : la suite peut avoir des trous (Q51). Le préfixe est lu à la création : le changer ne renumérote aucun ticket et la suite continue (`SAV-000002` puis `TST-000003`) ; au-delà de 999 999, le nombre garde tous ses chiffres (Q55).

## R29 — Pièces jointes : tailles et types
- Fichiers reçus : chaque message portant un fichier reçoit une pièce jointe au statut `pending` avec la référence Telegram du fichier (une photo : sa plus grande taille) (Q40) ; téléchargés en arrière-plan à la réception, jusqu'à 20 Mo (limite de téléchargement de la Bot API), puis stockés en privé. Au-delà, le message s'affiche avec la mention « fichier trop volumineux pour être récupéré » et la conversation n'est pas bloquée.
- Fichiers envoyés par les agents : 20 Mo maximum. Types autorisés : images, PDF, documents bureautiques, audio et vidéo courants (Q10) ; liste exacte, vérifiée sur le contenu du fichier : JPEG, PNG, WebP, GIF, PDF, Word, Excel, PowerPoint, OpenDocument, texte, CSV, MP3, M4A, OGG, MP4 et MOV. Une réponse porte au plus un fichier ; le texte saisi devient sa légende (1 024 caractères au plus) ; les images JPEG, PNG et WebP de 10 Mo au plus partent comme photo, les autres fichiers comme document. Le fichier envoyé est stocké en privé comme un fichier reçu. Une note interne ne porte pas de fichier (Q42). Le type est lu dans le contenu par une liste fermée de types ; tout autre contenu (archive non reconnue, fichier vide, HTML, SVG, exécutable renommé) est refusé. « 10 Mo » d'une photo vaut 10 000 000 octets, et une image aux dimensions refusées par Telegram (largeur + hauteur au-delà de 10 000 pixels, rapport entre les côtés au-delà de 20) part comme document. Le fichier est vérifié et stocké avant l'enregistrement de la réponse, relu sur le disque privé à chaque tentative ; un fichier refusé par Telegram reste stocké et « Réessayer » le renvoie ; un fichier absent du disque à l'envoi met la réponse en échec sans appel à Telegram (Q48).
- Récupération d'un fichier reçu : 3 tentatives au plus, puis statut `failed` et la mention « Le fichier n'a pas pu être récupéré. », sans bloquer la conversation (Q42). La récupération part dès la réception ; une limitation de Telegram (429) ne compte pas comme une tentative. La limite se règle par `ATTACHMENT_MAX_SIZE_MB` ; un fichier qui la dépasse à l'annonce, à `getFile` ou au téléchargement passe `too_large` sans être stocké. Le type et la taille enregistrés sont ceux du fichier stocké. Aucun fichier n'est supprimé en V1 (Q47).

## R30 — Désactivation d'un compte
La désactivation d'un compte ferme immédiatement ses sessions ouvertes et coupe son accès aux canaux temps réel (Q17). L'événement `session.terminated` fait quitter ses canaux à l'interface ouverte, qui affiche la connexion avec « Votre compte a été désactivé. » ; tout nouvel abonnement est refusé. Un changement de rôle ou un retrait d'équipe ne coupe pas un abonnement déjà accordé : seuls des identifiants peuvent encore arriver, et chaque rechargement suit les nouveaux droits (Q49).

L'application garde toujours au moins un administrateur actif. Un administrateur ne peut pas désactiver son propre compte ni se retirer le rôle administrateur ; la désactivation ou la rétrogradation du dernier administrateur actif est refusée. Les comptes désactivés ne comptent pas (Q33).

## R31 — Messages et tickets
Un ticket peut être lié à des messages d'une seule conversation : celle d'où il a été créé. Des messages de cette conversation peuvent être ajoutés plus tard à un ticket existant (Q18). Un même message peut être lié à plusieurs tickets (Q19). Un ticket créé sans conversation n'est lié à aucun message (Q20). Ne jamais créer de ticket automatiquement à la réception d'un message.

Seuls les messages entrants et les réponses se lient à un ticket, jamais une note interne ; un lien ne se retire pas en V1. Une pastille ou un ticket de la conversation n'apparaît qu'à qui voit ce ticket (Q51).

Un ajout vers un ticket d'une autre conversation, sans conversation ou hors du périmètre répond « introuvable » ; une note interne, un message d'une autre conversation, inconnu ou en double refuse toute l'action. Le serveur vérifie la conversation du message et celle du ticket dans la transaction qui écrit le lien ; deux ajouts simultanés du même message ne le lient qu'une fois (Q56).

## R32 — Commentaires internes de ticket
Chaque ticket porte un fil de commentaires internes, visibles par tous ceux qui voient le ticket. Un commentaire n'est jamais envoyé à Telegram et ne passe jamais par la file d'envoi. Il peut mentionner un collègue (R18). Chaque commentaire est historisé (F18) (Q24).

Un commentaire est un texte de 1 à 4 096 caractères, sans fichier ; il ne se modifie ni ne se supprime en V1 et ne change ni le statut, ni l'échéance, ni l'affectation du ticket (Q52). Un ticket « Résolu » ou « Fermé » se commente aussi ; le commentaire ne le rouvre pas et ne change pas sa date de modification. Seul le texte vient de la requête ; un fichier, quel que soit le champ, refuse le commentaire avec « Un commentaire ne peut pas porter de fichier. » (Q58).
