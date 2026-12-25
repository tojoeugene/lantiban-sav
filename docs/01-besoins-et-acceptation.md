# 01 — Cahier des besoins et critères d'acceptation

## 1. Objectif

Mettre à disposition d'une entreprise un tableau de bord web unique pour recevoir, lire, organiser et traiter les messages Telegram privés et les messages des groupes reliés à ses bots.

Les agents doivent pouvoir répondre aux personnes, se répartir les conversations et créer des tickets SAV à partir d'un ou plusieurs messages.

## 2. Utilisateurs

### 2.1 Administrateur
- Configure les bots Telegram.
- Crée et gère les comptes utilisateurs et les équipes.
- Attribue les rôles.
- Peut consulter et gérer l'ensemble des conversations et tickets.

### 2.2 Superviseur
- Consulte les conversations et tickets de son périmètre d'équipe.
- Attribue ou réattribue les conversations et tickets.
- Suit le travail des agents de son équipe.

### 2.3 Agent relation client
Rôle technique `agent`, affiché « Agent relation client ».
- Consulte les conversations auxquelles son équipe ou son compte lui donne accès.
- Répond aux messages.
- Ajoute des notes internes.
- Crée et met à jour les tickets autorisés.
- Utilise les tags et les réponses prédéfinies.
- Peut confier un ticket de suivi à n'importe quelle équipe, y compris celle d'un manager ou d'un administrateur, et le suivre ensuite (Q25).

### 2.4 Intervenant (Q21)
Personne qui reçoit des tâches sans faire de relation client (technicien, entrepôt, comptabilité).
- Consulte les tickets de son périmètre et, en lecture seule, uniquement les messages liés à ces tickets.
- Change le statut de ces tickets et les commente (Q24).
- S'affecte un ticket non affecté de son équipe.
- Ne voit pas les conversations, ne répond jamais sur Telegram et ne crée pas de ticket.

### 2.5 Observateur
- Consulte les éléments auxquels il a accès.
- Ne peut pas envoyer de réponse ni modifier les éléments.

Les autorisations doivent être vérifiées par le serveur, même si un bouton est masqué dans l'interface.

Le détail des droits par rôle est fixé par la matrice de [R17](02-regles-metier.md#r17--droits-daccès) (Q03).

## 3. Fonctionnalités indispensables

Chaque numéro est une exigence à réaliser et à tester.

### F01 — Connexion des utilisateurs
Chaque membre de l'équipe dispose d'un compte personnel avec identifiant et mot de passe.

La connexion se fait par **adresse e-mail** et mot de passe. Il n'y a ni inscription publique ni « mot de passe oublié » en libre-service : l'administrateur génère un nouveau mot de passe depuis la gestion des utilisateurs (F02). Les tentatives de connexion sont limitées à 5 par minute (Q05).

En production, un mot de passe compte au moins 12 caractères, avec majuscules et minuscules, chiffres et symboles, sans vérification en ligne des fuites ; en développement, 8 caractères suffisent (Q31). Il n'existe aucun compte par défaut : le premier administrateur est créé sur le serveur par la commande `php artisan sav:create-admin`, qui demande le nom, l'adresse e-mail et le mot de passe saisi deux fois (Q32).

**Critère d'acceptation :** un utilisateur autorisé peut se connecter et se déconnecter. Un utilisateur non connecté ne peut accéder à aucune page privée. Un compte désactivé ne peut plus ouvrir de session, et ses sessions déjà ouvertes ainsi que son accès au temps réel sont coupés immédiatement (Q17) : ses écrans ouverts quittent le temps réel et affichent la connexion avec « Votre compte a été désactivé. » (Q49).

### F02 — Gestion des utilisateurs, rôles et équipes
L'administrateur peut créer, modifier et désactiver des utilisateurs, créer des équipes et affecter des utilisateurs à une ou plusieurs équipes. Il attribue un rôle : administrateur, superviseur, agent relation client, intervenant (Q21) ou observateur.

L'administrateur peut aussi générer un nouveau mot de passe aléatoire pour un utilisateur. Ce mot de passe est affiché une seule fois, pour être transmis à l'utilisateur (Q05).

L'application garde toujours au moins un administrateur actif : un administrateur ne peut ni désactiver son propre compte ni se retirer le rôle administrateur, et personne ne peut désactiver ou rétrograder le dernier administrateur actif (Q33).

**Critère d'acceptation :** l'administrateur peut créer une équipe, y ajouter un agent et lui attribuer un rôle. Un utilisateur sans droit d'administration ne peut pas modifier les comptes ou les rôles. Après génération d'un nouveau mot de passe, l'ancien ne permet plus de se connecter. La désactivation ou la rétrogradation du dernier administrateur actif est refusée (Q33).

### F03 — Configuration des bots Telegram
L'administrateur peut enregistrer un bot avec son nom, son identifiant et son token. Le token est conservé de manière protégée. L'application permet de vérifier si le bot est correctement configuré.

L'administrateur choisit l'**équipe par défaut** du bot. Chaque nouvelle conversation reçue par ce bot est rattachée à cette équipe, sans agent affecté (Q02, [R26](02-regles-metier.md#r26--équipe-par-défaut-dun-bot)).

**Critère d'acceptation :** un administrateur peut enregistrer un token valide et voir le bot comme opérationnel. Un token invalide produit un message d'erreur compréhensible. Le token n'est jamais affiché en clair après son enregistrement.

### F04 — Réception des messages privés
L'application reçoit les nouveaux messages privés envoyés aux bots configurés, dans les limites de la Bot API.

Chaque message garde son type (texte, photo, document, message vocal…) et son contenu : le texte, sinon la légende. Un fichier reçu est enregistré comme référence en attente de récupération ; une modification Telegram met à jour le message existant (R13, Q35, Q40).

**Critère d'acceptation :** lorsqu'un utilisateur envoie un message au bot, le message apparaît une seule fois dans la boîte de conversations avec son auteur et sa date.

### F05 — Réception des messages de groupes
L'application reçoit les messages accessibles au bot dans les groupes où il est présent. Elle conserve le groupe d'origine et l'auteur du message.

Dans un groupe à sujets, chaque sujet a sa propre conversation, avec le nom du sujet quand Telegram le fournit (Q36, Q39). Les membres du chat et la présence du bot sont tenus à jour ; les messages de service (arrivées, départs, titre, sujets) ne créent pas de message (Q34, Q39).

**Critère d'acceptation :** dans un groupe de test correctement configuré, un message ordinaire autorisé par les paramètres Telegram apparaît dans la conversation du groupe, avec son auteur. Un même update reçu plusieurs fois ne crée pas plusieurs messages.

### F06 — Boîte unifiée des conversations
L'application présente dans une même interface les conversations privées et les conversations de groupes. L'utilisateur peut ouvrir une conversation et consulter les messages dans l'ordre chronologique.

Chaque conversation a un statut (ouverte, fermée) et une priorité (basse, normale, haute, urgente), selon [R25](02-regles-metier.md#r25--statut-et-priorité-des-conversations) (Q01). Fermer, rouvrir ou changer la priorité demande une valeur précise ; une valeur déjà en place ne change rien. Chaque changement est inscrit à l'historique avec l'ancienne et la nouvelle valeur (Q46).

La liste est triée par date du dernier message (entrant ou réponse, jamais une note) et affiche 50 conversations par page ; le détail affiche les 50 derniers messages, puis les précédents à la demande (Q43).

La liste, le compteur de navigation et le fil ouverts se mettent à jour en direct, sans rechargement manuel, à l'arrivée d'un message, d'une note, d'un statut d'envoi, d'un fichier reçu ou d'un changement de statut ou de priorité, chez les seuls utilisateurs qui voient la conversation. Sans connexion temps réel, un bandeau l'indique et ces écrans se rechargent toutes les 30 secondes (Q28, Q49).

**Critère d'acceptation :** un agent autorisé peut passer d'une conversation privée à une conversation de groupe, ouvrir chacune et voir ses messages classés du plus ancien au plus récent.

### F07 — Réponse aux messages
Un agent autorisé peut rédiger et envoyer une réponse depuis le tableau de bord. Il peut répondre à un message précis lorsque Telegram le permet.

« Réessayer » relance le même message. Un refus de Telegram s'affiche en français, la description d'origine restant conservée. Une réponse vide ou de plus de 4 096 caractères est refusée ; si Telegram ne trouve plus le message cité, la réponse part sans citation (Q41). Une erreur temporaire de Telegram est réessayée 3 fois, puis la réponse passe en échec ; un envoi dont l'issue est inconnue passe « Envoi incertain », sans nouvel appel (Q45). Une réponse peut porter un seul fichier, avec ou sans texte ; elle suit la même file, les mêmes statuts et la même relance qu'une réponse texte (Q48).

**Critère d'acceptation :** après confirmation de Telegram, la réponse apparaît dans la conversation avec le statut envoyé. Si Telegram refuse l'envoi, le message apparaît en échec avec une indication exploitable. L'auteur interne de la réponse est conservé.

### F08 — Notes internes
Un agent autorisé peut ajouter une note visible dans le tableau de bord mais jamais envoyée à Telegram.

Une note contient du texte seulement, 4 096 caractères au plus, sans citation ni fichier ; une note vide est refusée. Elle ne change ni les non-lus, ni la date du dernier message, ni le statut de la conversation (Q41, Q46).

**Critère d'acceptation :** une note interne est visible par les utilisateurs autorisés de l'application et n'est jamais transmise à la Bot API. Elle est clairement différenciée d'un message Telegram.

### F09 — Création et gestion des tickets
Un utilisateur autorisé peut créer un ticket à partir d'une conversation ou d'un ou plusieurs messages sélectionnés, ou **sans conversation** depuis la liste des tickets (Q20). Il définit un titre, une description, une priorité, un statut, une échéance facultative (Q23), une équipe et un responsable facultatif.

- **Équipe au choix (Q25) :** à la création, toutes les équipes sont proposées, y compris celle d'un manager ou d'un administrateur. Le responsable doit appartenir à l'équipe choisie (R16). Le créateur devient le **demandeur** et garde le ticket dans son périmètre.
- **Ajout à un ticket existant (Q18) :** des messages sélectionnés peuvent être ajoutés à un ticket existant de la même conversation.
- **Un message, plusieurs tickets (Q19) :** un même message peut être lié à plusieurs tickets.
- **Commentaires internes (Q24) :** chaque ticket porte un fil de commentaires internes, jamais envoyés à Telegram.
- **En retard (Q23) :** un ticket est en retard si son échéance est passée et que son statut n'est ni résolu ni fermé.

Statuts : nouveau, ouvert, en attente, résolu, fermé.  
Priorités : basse, normale, haute, urgente.  
Numéro de ticket : voir [R28](02-regles-metier.md#r28--numéro-de-ticket) (Q13).

Le titre et l'équipe sont obligatoires ; le statut vaut « Nouveau » et la priorité « Normale » par défaut. Depuis une conversation, le ticket part d'au moins un message choisi parmi les messages entrants et les réponses, jamais une note interne, 50 au plus par action. L'équipe et le responsable choisis sont enregistrés par le service d'affectation. Un lien entre un message et un ticket ne se retire pas ; un utilisateur ne voit en pastille que les tickets de son périmètre (Q51). Toute transition de statut est permise ; un commentaire compte 4 096 caractères au plus et ne se modifie ni ne se supprime ; chaque création, modification, changement de statut, ajout de messages et commentaire entre à l'historique affiché dans le ticket (Q52). Une saisie refusée n'enregistre rien et ne consomme pas de numéro ; un ticket créé « Fermé » ne reçoit que sa date de fermeture ; la création écrit `ticket.created` puis `ticket.assigned` (équipe et responsable) et une ligne d'affectation, même sans responsable (Q55). Depuis des messages, l'équipe de la conversation et la fiche commune aux auteurs sont proposées ; l'utilisateur reste dans la conversation ; un ajout ne lie que les messages pas encore liés et vers un ticket de la même conversation, sinon le ticket est introuvable ; le panneau de contexte liste au plus les 50 tickets visibles les plus récents (Q56). « Modifier » ouvre un dialogue (titre, description, priorité, échéance, client) ; le statut se change par un menu du détail ; une modification sans changement n'écrit rien ; « Résolu » efface la date de fermeture ; « En retard » s'affiche à côté de l'échéance, au chargement de la page (Q57). Le fil « Commentaires internes » montre tous les commentaires du ticket sur fond jaune ; un ticket se commente quel que soit son statut, sans changer ni son statut ni sa date de modification ; une requête avec fichier est refusée ; `ticket.comment_added` a le ticket pour sujet et l'identifiant du commentaire pour seul détail (Q58).

**Critère d'acceptation :** un agent peut sélectionner plusieurs messages d'une conversation, créer un ticket et retrouver ces messages liés au ticket. Il peut ajouter un message ultérieur au même ticket, et lier un message à deux tickets. Un superviseur peut créer un ticket sans conversation et l'affecter à un agent. Un agent peut confier un ticket à l'équipe Direction et le retrouver ensuite dans « Mes demandes ». Le ticket conserve son statut, sa priorité, son échéance et son responsable après rechargement de la page.

### F10 — Consultation des tickets
Les utilisateurs autorisés peuvent consulter la liste des tickets, ouvrir un ticket et consulter son historique, ses commentaires internes et les messages qui lui sont associés. La liste propose les vues « Mes tickets », « Mes demandes » (tickets créés par l'utilisateur, Q25), « Mon équipe » et « Non affectés », et un filtre « En retard » (Q23).

« Mes tickets » est la vue par défaut ; « Tous » est réservée à l'accès global ; la liste est triée par date de création, 50 lignes par page. Tout utilisateur qui voit un ticket lit ses messages liés, en lecture seule, même sans voir la conversation. Les écrans de ticket se mettent à jour au rechargement ; leur diffusion en direct vient avec le Lot 5 (Q53). Au Lot 5, la liste, le détail, le compteur et les pastilles se mettent à jour en direct chez les seuls utilisateurs qui voient le ticket (Q63). Un ticket ouvert qui sort du périmètre laisse place à la liste ; une saisie, un dialogue ouvert, la vue et les filtres survivent à chaque rechargement en direct (Q73). La vue et les filtres s'écrivent dans l'URL (`vue`, `statut`, `priorite`, `equipe`, `agent_id`, `en_retard`) ; une valeur inconnue, ou « Tous » sans l'accès global, est ignorée ; aucune vue n'écarte les tickets résolus ou fermés ; « Effacer les filtres » garde la vue ; le compteur de navigation compte les tickets nouveaux, ouverts ou en attente dont l'utilisateur est responsable (Q59). Qui voit un ticket sans voir sa conversation est averti qu'il n'en lit que les messages liés ; aucune autre information de la conversation ne lui est envoyée, et l'accès cesse dès que le ticket sort de son périmètre (Q60).

**Critère d'acceptation :** un agent voit les tickets de son périmètre et peut ouvrir un ticket autorisé. Un utilisateur non autorisé ne peut pas accéder au ticket en saisissant directement son URL. Un intervenant voit les messages liés à son ticket mais n'accède pas à la conversation (Q21).

### F11 — Affectation et transfert
Les utilisateurs autorisés peuvent affecter une conversation ou un ticket à une équipe et, si nécessaire, à un agent. Un agent ou un intervenant peut s'affecter un élément non affecté de son équipe. Un superviseur ou administrateur peut réattribuer un élément ; un superviseur ou un administrateur peut aussi créer un ticket et l'affecter directement à un agent (Q20).

**Critère d'acceptation :** après affectation, l'équipe et l'agent responsables sont affichés. L'historique conserve l'ancien responsable, le nouveau responsable, l'auteur du changement et la date.

Confier un élément à un collègue ou changer son équipe demande le droit de réaffecter, limité aux équipes du superviseur ; l'agent et l'intervenant peuvent seulement s'affecter un élément sans responsable de leur équipe. L'agent d'une conversation doit pouvoir y répondre. Une affectation ne change rien d'autre, et une affectation identique n'écrit rien (Q61). Les droits, l'équipe et l'agent sont revérifiés au moment de l'écriture, sur l'état réel de l'élément (Q70). Un ticket suit les mêmes règles ; son responsable peut être tout membre actif de l'équipe. L'ancien responsable d'un ticket sorti de son périmètre perd aussitôt l'accès au ticket, à ses messages liés et à leurs fichiers. `A` ouvre l'affectation de l'élément ouvert et `?` l'aide des raccourcis (Q71).

### F12 — Fiche client et participants Telegram
L'application distingue la fiche client de l'identité Telegram d'une personne. Elle conserve les identifiants Telegram numériques, le nom et le nom d'utilisateur disponibles. Une fiche client peut être associée à une ou plusieurs identités Telegram.

Le nom du client est obligatoire ; une identité peut être liée à plusieurs fiches et un lien se retire ; aucune fiche n'est supprimée en V1 ; la liste des clients est triée par nom avec un filtre sur le nom (Q50). Le dialogue « Lier à un client » propose au plus 20 fiches et pré-remplit le nom d'une fiche créée ; une fiche montre au plus 50 conversations liées, les plus récentes d'abord ; une modification sans changement n'entre pas à l'historique (Q54).

**Critère d'acceptation :** le même participant Telegram peut apparaître dans plusieurs groupes sans être créé comme une nouvelle personne à chaque fois. Une modification de nom d'utilisateur ne crée pas une nouvelle identité Telegram.

### F13 — Tags internes
Les utilisateurs autorisés peuvent créer et appliquer des tags internes aux clients, participants, conversations et tickets. Les administrateurs et superviseurs créent, renomment et suppriment les tags ; les agents appliquent les tags existants (Q15).

Un nom de tag compte 50 caractères au plus et est unique sans tenir compte de la casse ; supprimer un tag le retire partout sans supprimer d'élément ; ni couleur ni filtre par tag en V1 (Q66). Le nombre d'utilisations d'un tag couvre toute l'entreprise ; un tag supprimé entre-temps est refusé à l'ajout (Q76).

**Critère d'acceptation :** un tag ajouté à une conversation ou un ticket reste visible après rechargement. Les tags internes ne sont jamais envoyés à Telegram.

### F14 — Mentions
Dans les notes internes, un utilisateur peut mentionner un collègue afin de lui signaler un élément. Dans un message Telegram public, un agent peut mentionner un participant lorsque l'identité Telegram et les informations nécessaires sont disponibles.

Une mention interne, dans une note ou un commentaire de ticket, ne désigne qu'un collègue actif qui voit déjà l'élément (Q64). Une mention Telegram ne s'emploie que dans une réponse à un groupe et ne désigne qu'un membre présent, par son nom d'utilisateur ou, à défaut, par son identifiant Telegram (Q65). Le menu propose aussi un observateur qui voit l'élément ; un `@` collé à un mot n'est jamais une mention (Q74). Seuls les membres du groupe déjà vus par l'application sont proposés : Telegram ne donne pas la liste des membres à un bot (Q75).

**Critère d'acceptation :** une mention interne identifie le collègue dans l'application et crée une notification interne. Une mention Telegram utilise les informations d'entité fournies par Telegram et ne fabrique pas un nom d'utilisateur.

### F15 — Notifications internes
L'application signale aux utilisateurs les événements utiles liés à leur travail, notamment une nouvelle conversation ou un ticket qui leur est affecté, une mention interne, une réaffectation, et, pour le demandeur d'un ticket, chaque changement de statut (Q25).

L'auteur d'une action, un compte désactivé et un compte qui ne voit pas l'élément ne sont jamais notifiés ; une affectation à une équipe sans agent ne notifie personne ; l'ancien responsable est notifié s'il voit encore l'élément (Q62). Changer seulement l'équipe, en gardant le même responsable, ne notifie personne (Q72).

**Critère d'acceptation :** l'utilisateur concerné voit une notification dans l'application et peut ouvrir l'élément correspondant. Un utilisateur non concerné ne reçoit pas cette notification.

### F16 — Réponses prédéfinies
Les utilisateurs autorisés peuvent enregistrer et utiliser des textes de réponse réutilisables. Les réponses prédéfinies sont partagées par toute l'entreprise : les administrateurs et superviseurs les gèrent, les agents les utilisent (Q14).

Titre de 100 caractères au plus, texte de 4 096 au plus ; le texte choisi s'insère au curseur sans effacer la saisie, dans une réponse seulement (Q67). Il s'insère tel qu'enregistré, sans remplacer le texte sélectionné ; deux réponses peuvent porter le même titre (Q77).

**Critère d'acceptation :** un agent peut choisir une réponse prédéfinie, l'insérer dans le champ de réponse, la modifier puis l'envoyer. Le texte n'est pas envoyé automatiquement au simple fait de le sélectionner.

### F17 — Tableau de bord
Le tableau de bord affiche au minimum les volumes de conversations ouvertes, non affectées et urgentes, ainsi que les tickets ouverts.

Définitions (Q01) :
- conversations ouvertes : statut ouverte ;
- conversations non affectées : ouvertes et sans agent affecté ;
- conversations urgentes : ouvertes et de priorité urgente ;
- tickets ouverts : tickets aux statuts nouveau, ouvert ou en attente.

Le tableau de bord affiche aussi « Mes tâches » : les tickets affectés à l'utilisateur, les plus urgents et les plus en retard d'abord. Pour un intervenant, qui n'a pas accès aux conversations, les quatre chiffres deviennent : mes tickets ouverts, en retard, urgents, et non affectés de mon équipe (Q21).

**Charge de l'équipe (Q22) :** un écran réservé aux superviseurs (leurs équipes) et aux administrateurs (toutes les équipes) affiche une ligne par membre : conversations ouvertes affectées, tickets nouveaux, ouverts et en attente, dont haute ou urgente, dont en retard. Chaque nombre ouvre la liste filtrée correspondante. L'écran permet d'affecter les tickets non affectés de l'équipe. Chaque ligne compte les seuls éléments de l'équipe choisie ; un compte désactivé ou retiré qui garde des éléments en cours reste affiché (Q69). Chaque nombre est un lien, zéro et total compris ; la colonne des conversations est sans objet pour qui ne peut pas répondre. Une affectation depuis la charge ne vaut que pour un ticket encore sans responsable (Q79).

Chaque chiffre du tableau de bord ouvre une liste qui compte les mêmes éléments. « Mes tâches » trie par retard, puis priorité, puis échéance ; l'observateur voit les chiffres sans les listes de travail (Q68). Les autres listes de tickets suivent le même ordre ; est en lecture seule qui ne peut ni répondre ni changer le statut d'un ticket (Q78).

**Critère d'acceptation :** les nombres affichés correspondent aux enregistrements présents en base pour le périmètre de l'utilisateur. Les éléments hors de son périmètre ne sont pas comptabilisés dans ses vues restreintes. Un agent n'accède pas à l'écran Charge de l'équipe.

### F18 — Historique des actions
L'application conserve les actions importantes : création et modification d'un ticket, changement de statut ou d'échéance, ajout de messages à un ticket, affectation, ajout de note ou de commentaire et envoi de réponse. Le détail du ticket affiche ses 200 dernières actions, une phrase par enregistrement (Q57). Le panneau de contexte d'une conversation affiche ses 50 dernières actions (Q61), avec l'ancien et le nouveau responsables d'une réaffectation (Q70), les fiches client et participant les leurs, tags compris (Q66). Une fiche n'affiche que les lignes dont elle est le sujet (Q76).

**Critère d'acceptation :** pour chaque action enregistrée, l'application permet d'identifier l'utilisateur, l'action, l'élément concerné et la date.

### F19 — Pièces jointes
L'application affiche les pièces jointes reçues via Telegram lorsque leur type est pris en charge par la Bot API. Les fichiers sont stockés de manière privée. Les agents peuvent envoyer les types de fichiers pris en charge par Telegram. Les limites de taille et les types autorisés sont fixés par [R29](02-regles-metier.md#r29--pièces-jointes--tailles-et-types) (Q10). La réception (Lot 2) enregistre la référence du fichier au statut en attente ; le téléchargement et l'affichage suivent au Lot 3 (Q40). Les images s'affichent en aperçu, les autres fichiers se téléchargent. Une réponse porte au plus un fichier, dont le texte saisi devient la légende ; une note interne ne porte pas de fichier (Q42). Le fichier reçu est récupéré en arrière-plan dès sa réception ; son type est lu dans son contenu ; seul un utilisateur qui voit le message le télécharge, les autres reçoivent une page introuvable ; les pièces jointes restées en attente se récupèrent par une commande (Q47). Le fichier envoyé par un agent est vérifié sur son contenu et sa taille avant tout enregistrement, stocké en privé, puis envoyé comme photo ou comme document ; il s'affiche et se télécharge comme un fichier reçu ; un fichier refusé par Telegram reste stocké et « Réessayer » le renvoie (Q48).

**Critère d'acceptation :** un agent autorisé peut consulter une pièce jointe reçue. Un utilisateur sans accès à la conversation ne peut pas télécharger le fichier. Un fichier non pris en charge produit un message d'information et ne bloque pas la conversation.

## 4. Règles métier

Les règles détaillées et obligatoires figurent dans [02 — Règles métier](02-regles-metier.md). Elles s'appliquent à toutes les fonctionnalités ci-dessus.

## 5. Hors périmètre de la première version

Ne pas développer dans cette version :
- Telegram Business et l'envoi au nom d'un compte Telegram personnel.
- Connexion des agents avec leur propre compte Telegram.
- WhatsApp, e-mail, Facebook Messenger ou autre canal.
- Application mobile native.
- Portail client externe.
- Plusieurs entreprises dans une même installation.
- Import complet de l'historique Telegram antérieur à l'installation du bot.
- Récupération générale des messages supprimés sur Telegram.
- Réponses automatiques par intelligence artificielle.
- Génération automatique de tickets par intelligence artificielle.
- Facturation, paiement ou gestion commerciale.
- SLA, rapports avancés et règles d'automatisation configurables. L'échéance d'un ticket (Q23) et l'écran Charge de l'équipe (Q22) restent de simples dates et compteurs : pas de calcul de délai, pas d'escalade automatique.
- Types de ticket : les tags suffisent (Q25).
- Canaux Telegram (`channel`) : les publications de canal sont ignorées (Q11).
- Inscription publique, vérification d'e-mail et « mot de passe oublié » en libre-service (Q05, Q06).
- Interface multilingue : l'interface est en français uniquement (Q16).
- Écran de modification des droits par rôle : la matrice est centralisée dans le code (Q03).
- Écran de paramétrage du numéro de ticket : le préfixe se règle par configuration (Q13).
- Fonctionnalités non listées dans la section 3.

## 6. Références

- Écrans : [03 — Écrans et parcours](03-ecrans-et-parcours.md)
- Données : [04 — Données et relations](04-donnees-et-relations.md)
- Architecture : [05 — Architecture et déploiement](05-architecture-et-deploiement.md)
- Vérification : [06 — Plan de réalisation et tests](06-plan-de-realisation-et-tests.md)
