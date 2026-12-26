# 07 — Questions ouvertes à trancher

> Version : 1.37 — 26 décembre 2026 (Q81 complétée et reportée dans docs/05 §7, §9, §10 et §11 par la story 6.3, à confirmer)
> Destinataire : responsable du projet.
> Objet : décisions manquantes ou ambiguës relevées dans les documents 01 à 06. Tant qu'une question bloquante n'a pas de réponse, les agents IA doivent s'arrêter au lieu d'inventer une règle (README, règle 5).

## Comment répondre

Pour chaque question, remplir la ligne **Décision** : reprendre la recommandation (« OK reco »), choisir une autre option ou écrire sa propre réponse. Une fois les réponses données, elles seront reportées dans les documents 01 à 06. Ce fichier deviendra alors l'historique des décisions.

Les recommandations sont des **propositions**, pas des règles validées.

## État au 18 décembre 2026

Les questions Q01 à Q33 ont reçu une réponse. Les décisions sont reportées dans les documents 01 à 06, chacune avec un renvoi `(Qxx)`.

**Interprétations retenues pour les réponses qui n'étaient pas un simple « OK reco » :**

- **Q03 (« être smart et adaptable au futur ») :** les droits sont décrits par une **liste unique de permissions** (par exemple `conversations.reply`) et **une seule table de correspondance rôle → permissions**, centralisée dans le code. Les policies vérifient des permissions, jamais un nom de rôle. Ajouter un rôle ou changer un droit revient à modifier un seul fichier. Il n'y a pas d'écran de modification des droits en V1.
- **Q04 (option B) :** R17 est modifiée. Les clients et participants Telegram sont visibles par tout utilisateur connecté.
- **Q05 (« génération dans la gestion des users ») :** dans la gestion des utilisateurs, l'administrateur génère un nouveau mot de passe aléatoire. Il est affiché **une seule fois**, pour être transmis à l'utilisateur.
- **Q09 (« le plus facile à faire évoluer, modulaire ») :** option B. Une table `conversation_assignments` symétrique de `ticket_assignments`, avec de vraies clés étrangères, et un seul service d'affectation partagé dans `app/Domain/Assignments`. `activity_logs` continue d'enregistrer l'action (F18).
- **Q13 (« paramétrable ») :** préfixe défini par la variable `TICKET_NUMBER_PREFIX`, `SAV` par défaut. Pas d'écran de paramétrage en V1.
- **Q16 :** fuseau d'affichage `Indian/Antananarivo` (UTC+3), confirmé, réglable par la variable `APP_DISPLAY_TIMEZONE`. Le stockage reste en UTC (R20).
- **Q08 :** dépôt `https://github.com/tojoeugene/lantiban-sav`. Les agents IA de l'équipe ont le feu vert pour fusionner dans `main`, à condition que la vérification automatique passe.
- **F17, conséquence de Q01 :** « conversations urgentes » = conversations **ouvertes** de priorité urgente ; « tickets ouverts » = tickets aux statuts nouveau, ouvert ou en attente.

- **Q18 à Q25 (maquette UX) :** les précisions proposées sont confirmées (« OK reco », 17 décembre 2026) et reportées dans les documents 01 à 06 : rôle Intervenant (Q21), ticket sans conversation (Q20), ticket confié à toute équipe avec un demandeur qui garde le ticket dans son périmètre (Q25), échéance (Q23), commentaires internes (Q24), écran Charge de l'équipe (Q22), ajout de messages à un ticket et message dans plusieurs tickets (Q18, Q19, nouvelle règle R31).

- **Q26 à Q29 (socle d'architecture) :** les recommandations du [socle d'architecture](../_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md) sont confirmées (« ok pour tous les reco », 17 décembre 2026) et reportées dans les documents 02, 04, 05 et 06 : outils de vérification (Q26), envoi incertain (Q27), décisions techniques transverses (Q28), « en retard » au jour du fuseau d'affichage (Q29).

- **Q30 à Q33 (stories 1.1 et 1.2) :** les recommandations sont confirmées (« je confirme déjà tout cela », 18 décembre 2026) et reportées dans les documents 01, 02, 03, 05 et 06 : formats courts des dates (Q30, R20), politique de mot de passe (Q31, F01), commande `sav:create-admin` pour le premier administrateur (Q32, F01), au moins un administrateur actif (Q33, F02, R30).

- **Q77 et Q78 (stories 5.8 et 5.9) :** les recommandations sont confirmées (« ok reco », 25 décembre 2026) et reportées dans les documents 01, 03, 04 et 06 : réponses prédéfinies (Q77, F16), tableau de bord (Q78, F17).

**Encore ouvert :** Q34 (bot retiré d'un chat et messages de service), Q35 (message modifié) et Q36 (nom des sujets), relevées au découpage du Lot 2, puis Q37 (adresse du webhook, secret et état d'un bot), relevée au plan de la story 2.1, puis Q38 (messages privés entrants : clé de message, messages sans texte, fil), relevée au plan de la story 2.2, puis Q39 (groupes : sujet d'un message, membres du chat, messages de service), relevée au plan de la story 2.3, puis Q40 (types de message, fichiers reçus et modifications), relevée au plan de la story 2.4, puis Q41 (réponses), Q42 (pièces jointes) et Q43 (liste et détail des conversations), relevées au découpage du Lot 3, puis Q44 (ordre du fil et détails d'affichage de la boîte de conversations), relevée au plan de la story 3.1, puis Q45 (réponses : erreur réseau, échec après plusieurs essais, motif d'échec, textes du composeur), relevée au plan de la story 3.2, puis Q46 (notes internes et statut des conversations : longueur, composeur, concurrence, effets de la fermeture), relevée au plan de la story 3.3, puis Q47 (fichiers reçus : lancement de la récupération, tentatives, type réel, stockage, téléchargement, textes), relevée au plan de la story 3.4, puis Q48 (fichiers envoyés : type réel, photo ou document, limites d'envoi, refus, textes du composeur), relevée au plan de la story 3.5, puis Q49 (temps réel : canaux, événements diffusés, rechargement, secours, désactivation), relevée au plan de la story 3.6, puis Q50 (fiches clients et identités Telegram), Q51 (création d'un ticket et messages liés), Q52 (modification, statut, échéance, commentaires et historique d'un ticket) et Q53 (listes de tickets, vue de l'intervenant et temps réel des tickets), relevées au découpage du Lot 4, puis Q54 (fiches clients : textes, dialogue « Lier à un client », conversations liées, groupes connus, historique), relevée au plan de la story 4.1, puis Q55 (ticket sans conversation : textes, dialogue, numéro, historique, détail et listes), relevée au plan de la story 4.2, puis Q56 (tickets depuis des messages : refus, mode sélection, dialogues, pastilles, panneau de contexte, messages liés, historique), relevée au plan de la story 4.3, puis Q57 (modification et statut d'un ticket : dialogue « Modifier », menu « Statut », dates, « En retard », historique affiché), relevée au plan de la story 4.4, puis Q58 (commentaires de ticket : section, composeur, textes, ticket fermé, historique), relevée au plan de la story 4.5, puis Q59 (liste des tickets : paramètres d'URL, statuts des vues, menus, états vides, compteur), relevée au plan de la story 4.6, puis Q60 (messages liés lus sans voir la conversation : contenu montré, fichiers, durée de l'accès, temps réel), relevée au plan de la story 4.7, puis Q61 (affectation), Q62 (notifications internes), Q63 (temps réel des tickets et des affectations), Q64 (mentions internes), Q65 (mentions Telegram), Q66 (tags et historique des fiches), Q67 (réponses prédéfinies), Q68 (tableau de bord) et Q69 (charge de l'équipe), relevées au découpage du Lot 5, puis Q70 (affectation des conversations : droits à l'écriture, agent indisponible, textes, historique), relevée au plan de la story 5.1, puis Q71 (affectation des tickets : dialogue, ancien responsable, événement à la création, raccourcis clavier), relevée au plan de la story 5.2, puis Q72 (notifications internes : déclenchement, doublons, textes, élément inaccessible, cloche), relevée au plan de la story 5.3, puis Q73 (temps réel des tickets : identifiant porté, dernier signal, retour à la liste, écrans suivis), relevée au plan de la story 5.4, puis Q74 (mentions internes : menu, homonymes, texte modifié, ordre des refus, phrases), relevée au plan de la story 5.5, puis Q75 (mentions Telegram : membres connus, nom inséré, homonymes, refus), relevée au plan de la story 5.6, puis Q76 (tags : historique des participants, phrases, tag supprimé, nombre d'utilisations, textes), relevée au plan de la story 5.7, puis Q79 (charge de l'équipe : lien d'un ancien membre, ticket déjà pris, zéro, total, textes), relevée au plan de la story 5.10, puis Q80 (mise en ligne : serveur, domaine, certificat, secrets), Q81 (sauvegardes et restauration), Q82 (reprise, contrôle d'état, journaux) et Q83 (mise à jour et retour arrière), relevées au découpage du Lot 6, attendent la décision du responsable du projet. En attendant, les stories des Lots 2 à 6 suivent leurs recommandations. Le responsable du projet prévoit des ajustements de la maquette plus tard ; ils passeront par ce fichier.

## Synthèse

| # | Question | Bloque | Priorité |
|---|---|---|---|
| Q01 | Statuts et priorités des conversations | Lots 3 et 5 (F06, F17) | Bloquante |
| Q02 | Qui voit une nouvelle conversation non affectée | Lots 2 et 3 (F06, R17) | Bloquante |
| Q03 | Matrice des droits par rôle | Lot 1 et suivants (R17) | Bloquante |
| Q04 | Visibilité des clients et participants | Lot 4 (F12, R17) | Bloquante |
| Q05 | Identifiant de connexion et mot de passe oublié | Lot 1 (F01) | Bloquante |
| Q06 | Kit de démarrage Laravel | Lot 1 | Bloquante |
| Q07 | Réception Telegram en développement et validation des lots | Lot 2 | Bloquante |
| Q08 | Hébergement du code et intégration continue | Avant le Lot 1 | Bloquante |
| Q09 | Historique des affectations de conversation | Lot 5 (F11) | Importante |
| Q10 | Pièces jointes : tailles et types | Lot 3 (F19) | Importante |
| Q11 | Canaux Telegram (`channel`) | Lot 2 | Importante |
| Q12 | Sens du compteur « non lus » | Lot 3 | Secondaire |
| Q13 | Format du numéro de ticket | Lot 4 | Secondaire |
| Q14 | Réponses prédéfinies : partagées ou personnelles | Lot 5 (F16) | Secondaire |
| Q15 | Tags : qui les crée | Lot 5 (F13) | Secondaire |
| Q16 | Langue de l'interface et fuseau horaire | Lot 1 (R20) | Secondaire |
| Q17 | Compte désactivé avec une session ouverte | Lot 1 (F01) | Secondaire |
| Q18 | Ajouter des messages à un ticket existant | Lot 4 (F09) | Importante |
| Q19 | Un même message dans plusieurs tickets | Lot 4 (F09) | Importante |
| Q20 | Ticket créé sans conversation | Lot 4 (F09, F10) | Bloquante |
| Q21 | Profil qui travaille seulement sur les tickets | Lot 1 (R17) | Bloquante |
| Q22 | Vue de la charge des agents | Lot 5 (F17) | Importante |
| Q23 | Échéance des tickets | Lot 4 | Importante |
| Q24 | Commentaires internes sur un ticket | Lot 4 | Importante |
| Q25 | Ticket de suivi confié à un manager ou à une autre équipe | Lot 4 (F09, F11, R17) | Bloquante |
| Q26 | Outils de vérification : kit de démarrage ou CI | Lot 1 | Bloquante |
| Q27 | Envoi incertain après l'arrêt d'un worker | Lot 3 (F07, R10) | Importante |
| Q28 | Décisions techniques transverses (socle d'architecture) | Lots 1 à 6 | Importante |
| Q29 | Moment où un ticket devient « en retard » | Lots 4 et 5 (Q23, F17) | Secondaire |
| Q30 | Formats courts des dates | Lot 1 | Secondaire |
| Q31 | Politique de mot de passe | Lot 1 | Secondaire |
| Q32 | Création du premier administrateur | Lot 1 | Secondaire |
| Q33 | Désactivation de son propre compte et dernier administrateur | Lot 1 | Secondaire |
| Q34 | Bot retiré d'un chat et messages de service | Lot 2 (F05) | Secondaire |
| Q35 | Message modifié : effets et original inconnu | Lot 2 (R13) | Secondaire |
| Q36 | Nom des sujets d'un groupe à sujets | Lots 2 et 3 (R07) | Secondaire |
| Q37 | Bots : adresse du webhook, secret et état | Lot 2 (F03) | Secondaire |
| Q38 | Messages privés entrants : clé de message, messages sans texte, fil | Lot 2 (F04) | Secondaire |
| Q39 | Groupes : sujet d'un message, membres du chat, messages de service | Lot 2 (F05) | Secondaire |
| Q40 | Types de message, fichiers reçus et modifications | Lot 2 (F04, R13) | Secondaire |
| Q41 | Réponses : relance, refus de Telegram, message cité, conversation fermée | Lot 3 (F07, R10, R14, R25) | Secondaire |
| Q42 | Pièces jointes : aperçu, échec de récupération et envoi | Lot 3 (F19, R19, R29) | Secondaire |
| Q43 | Liste et détail des conversations : tri, pagination, compteurs, nom affiché | Lot 3 (F06, R27) | Secondaire |
| Q44 | Boîte de conversations : ordre du fil, conversation sans message, aperçu, panneau de contexte, filtres | Lot 3 (F06) | Secondaire |
| Q45 | Réponses : erreur réseau, échec après plusieurs essais, motif d'échec, textes du composeur | Lot 3 (F07, R10, R12) | Importante |
| Q46 | Notes internes et statut des conversations : longueur, composeur, concurrence, effets de la fermeture | Lot 3 (F08, R09, R25) | Importante |
| Q47 | Fichiers reçus : lancement de la récupération, tentatives, type réel, stockage, téléchargement, textes | Lot 3 (F19, R19, R29) | Importante |
| Q48 | Fichiers envoyés : type réel, photo ou document, limites d'envoi, refus, textes du composeur | Lot 3 (F07, F19, R10, R29) | Importante |
| Q49 | Temps réel : canaux, événements diffusés, rechargement, secours, désactivation | Lot 3 (F01, F06, R17, R27, R30) | Importante |
| Q50 | Fiches clients et identités Telegram : saisie, liaison, liste, fiches | Lot 4 (F12, R08, R17) | Secondaire |
| Q51 | Création d'un ticket et messages liés : champs, sélection, ajout, pastilles | Lot 4 (F09, R28, R31) | Importante |
| Q52 | Modification, statut, échéance, commentaires et historique d'un ticket | Lot 4 (F09, F10, F18, R15, R32) | Importante |
| Q53 | Listes de tickets, vue de l'intervenant et temps réel des tickets | Lots 4 et 5 (F10, R17, Q21, Q49) | Importante |
| Q54 | Fiches clients : textes, dialogue « Lier à un client », conversations liées, groupes connus, historique | Lot 4 (F12, F18, Q50) | Secondaire |
| Q55 | Ticket sans conversation : textes, dialogue, numéro, historique, détail et listes | Lot 4 (F09, F10, F18, R28, Q51) | Secondaire |
| Q56 | Tickets depuis des messages : refus, mode sélection, dialogues, pastilles, panneau de contexte, messages liés, historique | Lot 4 (F09, F18, R31, Q50, Q51) | Secondaire |
| Q57 | Modification et statut d'un ticket : dialogue « Modifier », menu « Statut », dates, « En retard », historique affiché | Lot 4 (F09, F10, F18, R15, Q52) | Secondaire |
| Q58 | Commentaires de ticket : section, composeur, textes, ticket fermé, historique | Lot 4 (F09, F10, F18, R32, Q52) | Secondaire |
| Q59 | Liste des tickets : paramètres d'URL, statuts des vues, menus, états vides, compteur | Lot 4 (F10, R17, Q53) | Secondaire |
| Q60 | Messages liés lus sans voir la conversation : contenu montré, fichiers, durée de l'accès, temps réel | Lot 4 (F10, R17, R19, Q21, Q49, Q53, Q56) | Importante |
| Q61 | Affectation des conversations et des tickets : droits, équipes et agents proposés, première ligne, effets | Lot 5 (F11, F18, R16, R17, Q09, Q55) | Importante |
| Q62 | Notifications internes : destinataires, contenu, accès perdu, lecture | Lot 5 (F15, R17, Q25) | Importante |
| Q63 | Temps réel des tickets et des affectations : canaux, événements, accès perdu | Lot 5 (F06, F10, F11, Q49, Q53, Q60) | Importante |
| Q64 | Mentions internes : collègues proposés, stockage, limite | Lot 5 (F14, R18, R32, Q24) | Importante |
| Q65 | Mentions Telegram : participants proposés, nom d'utilisateur ou identifiant | Lot 5 (F14, R18, Q41, Q48) | Importante |
| Q66 | Tags et historique des fiches : nom, suppression, couleur, filtre, historique | Lot 5 (F13, F18, Q15) | Secondaire |
| Q67 | Réponses prédéfinies : limites, insertion, suppression | Lot 5 (F16, Q14) | Secondaire |
| Q68 | Tableau de bord : liens des chiffres, ordre des tâches, listes, observateur | Lot 5 (F17, Q21, Q53, Q59) | Importante |
| Q69 | Charge de l'équipe : éléments comptés, anciens membres, liens, tickets libres | Lot 5 (F17, Q22) | Importante |
| Q70 | Affectation des conversations : droits à l'écriture, agent devenu indisponible, textes, historique | Lot 5 (F11, F18, R16, R17, Q61) | Importante |
| Q71 | Affectation des tickets : dialogue, ancien responsable, événement à la création, raccourcis | Lot 5 (F11, F18, R16, R17, Q61) | Importante |
| Q72 | Notifications internes : déclenchement, doublons, textes, élément inaccessible, cloche | Lot 5 (F15, R17, Q62) | Importante |
| Q73 | Temps réel des tickets : identifiant porté, dernier signal, retour à la liste, écrans suivis | Lot 5 (F10, R17, Q63) | Importante |
| Q74 | Mentions internes : menu, homonymes, texte modifié, ordre des refus, phrases | Lot 5 (F14, R18, Q64) | Importante |
| Q75 | Mentions Telegram : membres connus, nom inséré, homonymes, refus, affichage | Lot 5 (F14, R18, Q65, Q74) | Importante |
| Q76 | Tags : historique des participants, phrases, tag supprimé, nombre d'utilisations, textes | Lot 5 (F13, F18, Q54, Q66) | Importante |
| Q77 | Réponses prédéfinies : espaces, sélection, titres en double, auteur, filtre, messages, mentions | Lot 5 (F16, Q67) | Importante |
| Q78 | Tableau de bord : ordre des autres listes, lien « Mes demandes », lecture seule, textes, vue partagée, filtres combinés | Lot 5 (F17, Q21, Q68) | Secondaire |
| Q79 | Charge de l'équipe : lien d'un ancien membre, ticket déjà pris, zéro, total, textes | Lot 5 (F17, Q59, Q69, Q70) | Importante |
| Q80 | Mise en ligne : serveur, domaine, certificat, secrets, recette | Lot 6 (docs/05 §8 et §10, Q07) | Importante |
| Q81 | Sauvegardes et restauration : outil, destination, rétention, clés, réponses en attente | Lot 6 (docs/05 §11, R10) | Importante |
| Q82 | Exploitation : reprise du travail perdu, contrôle d'état, alertes, journaux, session | Lot 6 (docs/05 §7 et §11, R10) | Importante |
| Q83 | Mise à jour et retour à la version précédente | Lot 6 (docs/05 §12) | Importante |

---

## Questions bloquantes

### Q01 — Statuts et priorités des conversations

**Constat :** la table `conversations` contient `status` et `priority` (doc 04), et le tableau de bord doit compter les conversations « ouvertes » et « urgentes » (F17). Aucune valeur n'est définie : R15 ne concerne que les tickets. Le doc 03 §3.1 dit « si ces champs sont utilisés ».

**Options :**
- A. Statuts `ouverte` / `fermée`. Priorités identiques aux tickets : basse, normale, haute, urgente.
- B. Reprendre les cinq statuts des tickets.
- C. Pas de statut ni de priorité sur les conversations. F17 compte alors uniquement à partir des tickets.

**Recommandation :** A. Priorité par défaut : `normale`. Une conversation fermée **se rouvre automatiquement** à la réception d'un nouveau message entrant.

**Sous-question :** qui peut fermer une conversation ? Proposition : tout utilisateur qui peut y répondre.

**Décision :**
OK reco

### Q02 — Qui voit une nouvelle conversation non affectée

**Constat :** un nouveau message crée une conversation sans équipe ni agent (`team_id` nul). Un agent voit « les conversations auxquelles son équipe ou son compte lui donne accès » (01 §2.3). Personne ne voit donc une conversation qui n'a pas encore d'équipe, sauf l'administrateur.

**Options :**
- A. Chaque bot a une **équipe par défaut**. Une nouvelle conversation est rattachée à cette équipe, puis reste « non affectée » à un agent. Il faut ajouter la colonne `default_team_id` à `telegram_bots`.
- B. Les conversations sans équipe forment une file commune visible par tous les agents.
- C. Les conversations sans équipe ne sont visibles que par les administrateurs et superviseurs, qui les répartissent.

**Recommandation :** A. Elle reste cohérente avec R17 et le comptage « non affectées » de F17 a un sens clair : conversation sans agent.

**Décision :**
OK reco

### Q03 — Matrice des droits par rôle

**Constat :** les rôles sont décrits en phrases (01 §2), mais plusieurs cas restent ouverts. Un agent voit-il toutes les conversations de son équipe ou seulement les siennes ? Un agent peut-il s'affecter une conversation ? Un observateur voit-il les notes internes ? Les tests de droits ont besoin d'un tableau exact.

**Définition proposée du périmètre :** un élément est dans le périmètre d'un utilisateur si son équipe fait partie des équipes de l'utilisateur, ou s'il est affecté à cet utilisateur.

**Proposition de matrice :**

| Action | Admin | Superviseur | Agent | Observateur |
|---|---|---|---|---|
| Voir conversations, tickets, notes, pièces jointes, historique | Tout | Son périmètre | Son périmètre | Son périmètre (lecture seule) |
| Répondre sur Telegram | Oui | Périmètre | Périmètre | Non |
| Ajouter une note interne | Oui | Périmètre | Périmètre | Non |
| Créer ou modifier un ticket | Oui | Périmètre | Périmètre | Non |
| S'affecter une conversation ou un ticket non affecté | Oui | Périmètre | Périmètre | Non |
| Réaffecter un élément déjà affecté | Oui | Dans ses équipes | Non | Non |
| Appliquer des tags | Oui | Périmètre | Périmètre | Non |
| Gérer les tags et réponses prédéfinies | Oui | Oui | Non (utilise) | Non |
| Créer un client ou lier une identité Telegram | Oui | Oui | Oui | Non |
| Gérer utilisateurs, équipes, rôles, bots | Oui | Non | Non | Non |

**Recommandation :** valider ou corriger cette matrice. Elle deviendra la référence des tests de droits.

**Décision :**
Ok reco, faut etre smart et pouvoir adpater au futur si besoin

### Q04 — Visibilité des clients et participants

**Constat :** R17 demande d'appliquer les limites de visibilité aux clients, mais la table `customers` n'a ni équipe ni responsable.

**Options :**
- A. Un utilisateur voit un client ou un participant s'il est lié à au moins une conversation ou un ticket de son périmètre. L'administrateur voit tout.
- B. Les fiches clients sont communes à toute l'entreprise et visibles par tout utilisateur connecté. Les conversations et tickets restent, eux, filtrés.

**Recommandation :** B est plus simple et évite les doublons de fiches entre équipes, mais elle **modifie R17**. Si R17 doit rester stricte, choisir A.

**Décision :**
Ok reco B

### Q05 — Identifiant de connexion et mot de passe oublié

**Constat :** le doc 03 §1 laisse le choix entre identifiant et e-mail. Le doc 04 prévoit `email`. Rien n'est dit sur le mot de passe oublié.

**Recommandation :**
- Connexion par **e-mail**.
- **Pas de « mot de passe oublié » en libre-service** dans la V1 : l'administrateur définit un nouveau mot de passe. Aucun serveur d'envoi d'e-mails n'est donc nécessaire.
- Protection contre les tentatives répétées (doc 05 §10) : 5 essais par minute.

**Décision :**
Ok reco. Génération dans la gestion des users

### Q06 — Kit de démarrage Laravel

**Constat :** le kit officiel Laravel Vue (Inertia, Vue 3, TypeScript, Tailwind, shadcn-vue) correspond exactement à la stack retenue. Il inclut aussi l'inscription publique, la vérification d'e-mail et la réinitialisation du mot de passe, qui sont exclues de la V1 (doc 03 §1, Q05).

**Recommandation :** partir du kit officiel Vue et **supprimer** l'inscription, la vérification d'e-mail et la réinitialisation par e-mail dès le Lot 1.

**Décision :**
Ok reco

### Q07 — Réception Telegram en développement et validation des lots

**Constat :** Telegram n'appelle un webhook que sur une URL HTTPS publique, ce qu'un poste de développement n'a pas. Les validations des Lots 2 et 3 supposent un bot et un groupe de test réels.

**Recommandation :**
1. Les tests automatisés utilisent des **exemples d'updates Telegram en JSON** (privé, groupe, sujet, message édité, pièce jointe, doublon, bot retiré, update mal formé) et un **faux client HTTP Telegram**. Aucun appel réel n'est fait.
2. Une commande réservée au développement (`telegram:poll`, basée sur `getUpdates`) fait passer les messages dans **le même traitement** que le webhook. Elle est désactivée en production.
3. Le responsable fournit **un bot de test et un groupe de test avec sujets**, utilisés uniquement pour la recette manuelle en fin de lot.

**Questions :** la commande de développement est-elle acceptée ? Qui fournit le bot et le groupe de test ?

**Décision :**
OK reco, je fournis le bot de test et le groupe de test

### Q08 — Hébergement du code et intégration continue

**Constat :** le dépôt n'a pas de dépôt distant. Un développement en boucle par agents IA suppose que chaque modification soit vérifiée automatiquement.

**Recommandation :** dépôt GitHub (ou GitLab) avec une intégration continue qui lance à chaque push : tests Pest, Pint (style PHP), Larastan (analyse statique), ESLint et `vue-tsc`. Une story n'est terminée que si cette vérification passe.

**Questions :** quel hébergeur ? Qui valide la fusion des branches ?

**Décision :**
Voici le repo distant: https://github.com/tojoeugene/lantiban-sav

---

## Questions importantes

### Q09 — Historique des affectations de conversation

**Constat :** F11 exige l'historique des affectations pour les conversations **et** les tickets. Seule une table `ticket_assignments` existe (doc 04). F18 demande déjà d'enregistrer les affectations dans `activity_logs`.

**Options :**
- A. Utiliser `activity_logs` pour les conversations : action `conversation.assigned`, avec l'ancien et le nouveau responsable dans `details`.
- B. Ajouter une table `conversation_assignments` sur le modèle de `ticket_assignments`.

**Recommandation :** A, sans nouvelle table.

**Décision :**
Il faut choisir la maniere la plus facile de scale ou modulaire

### Q10 — Pièces jointes : tailles et types

**Constat :** F19 renvoie aux « types pris en charge par Telegram » sans fixer de limite. La Bot API standard limite le téléchargement d'un fichier par le bot à 20 Mo, et l'envoi d'un fichier par le bot à 50 Mo.

**Recommandation :**
- Fichiers reçus : téléchargés en arrière-plan à la réception, jusqu'à 20 Mo, puis stockés en privé. Au-delà, le message s'affiche avec la mention « fichier trop volumineux pour être récupéré ».
- Fichiers envoyés : 20 Mo maximum (limite interne). Types autorisés : images, PDF, documents bureautiques, audio et vidéo courants.

**Décision :**
Ok reco

### Q11 — Canaux Telegram (`channel`)

**Constat :** la table `telegram_chats` prévoit le type `channel`, mais R07 ne parle que de discussions privées et de groupes.

**Recommandation :** les canaux sont hors V1. Les updates `channel_post` sont enregistrés bruts (R22) avec le statut « ignoré », et aucune conversation n'est créée.

**Décision :**
Ok reco
---

## Questions secondaires

### Q12 — Sens du compteur « non lus »

**Constat :** `unread_count` est porté par la conversation, pas par l'utilisateur.

**Recommandation :** le compteur augmente à chaque message entrant. Il revient à zéro quand un utilisateur autorisé ouvre la conversation ou y répond. Il est commun à tous les utilisateurs, sans suivi par personne.

**Décision :**
OK reco

### Q13 — Format du numéro de ticket

**Recommandation :** numéro séquentiel avec préfixe, par exemple `SAV-000123`, sans remise à zéro annuelle.

**Décision :**
Ok reco. Paramétrable avec par défaut le préfixe

### Q14 — Réponses prédéfinies : partagées ou personnelles

**Recommandation :** réponses partagées par toute l'entreprise, gérées par les administrateurs et superviseurs, et utilisées par les agents (voir Q03).

**Décision :**
Ok reco

### Q15 — Tags : qui les crée

**Recommandation :** les administrateurs et superviseurs créent, renomment et suppriment les tags. Les agents appliquent les tags existants (voir Q03).

**Décision :**
Ok reco

### Q16 — Langue de l'interface et fuseau horaire

**Recommandation :** interface en français uniquement, sans système multilingue. Fuseau horaire d'affichage à fixer dans la configuration (R20).

**Question :** quel fuseau horaire ?

**Décision :**
ok reco mais à priori Madagascar mais à voir.

### Q17 — Compte désactivé avec une session ouverte

**Constat :** F01 dit qu'un compte désactivé ne peut plus *ouvrir* de session. Rien n'est dit pour une session déjà ouverte.

**Recommandation :** la désactivation ferme immédiatement les sessions ouvertes et coupe l'accès au temps réel.

**Décision :**
Ok reco

---

## Questions issues de la maquette UX

Relevées le 17 décembre 2026 pendant la conception de la maquette (`_bmad-output/initiative-sav-v1/ux-system-sav/`). Constat commun : dans un groupe client actif, les demandes arrivent en continu et deviennent des tâches confiées à des personnes qui ne font pas toutes de la relation client.

### Q18 — Ajouter des messages à un ticket existant

**Constat :** F09 ne prévoit que la *création* d'un ticket. Quand un client relance (« toujours pas réglé »), l'agent devrait créer un doublon.

**Recommandation :** action « Ajouter à un ticket existant » sur les messages sélectionnés, limitée aux tickets de la même conversation.

**Décision :**
OK reco

### Q19 — Un même message dans plusieurs tickets

**Constat :** un message de groupe peut contenir deux demandes différentes. La table `ticket_messages` le permet déjà, mais rien n'est décidé.

**Recommandation :** l'autoriser. Le message affiche une pastille par ticket.

**Décision :**
OK reco

### Q20 — Ticket créé sans conversation

**Constat :** F09 part toujours d'une conversation. Or un superviseur ou un administrateur doit pouvoir confier une tâche à un agent sans lien avec une conversation. `tickets.conversation_id` est déjà facultatif.

**Décision :**
Oui : un superviseur, un manager ou un administrateur peut créer des tickets et les affecter aux agents sans relation avec une conversation. Un agent de la relation client peut s'affecter lui-même un ticket pour le régler.

**Précisions (confirmées : « OK reco ») :**
- Bouton « Nouveau ticket » dans la liste des tickets. Le client reste facultatif.
- Tout rôle qui peut créer un ticket (R17) peut créer un ticket sans conversation, dans son périmètre.
- « Manager » correspond au rôle Superviseur existant : pas de nouveau rôle.

### Q21 — Profil qui travaille seulement sur les tickets

**Constat :** tout le monde ne fait pas de la relation client (techniciens, entrepôt, comptabilité). Ces personnes reçoivent des tickets mais ne doivent pas lire ni répondre aux conversations.

**Décision :**
Oui, il faut un système de tickets pour les agents qui n'ont pas accès aux conversations.

**Précisions (confirmées : « OK reco ») :**
- Nouveau rôle **Intervenant**. Le rôle Agent s'affiche « Agent relation client ».
- L'intervenant voit les tickets de son périmètre (R17) et, en lecture seule, **uniquement les messages liés** à ces tickets, pas le reste de la conversation.
- Il peut changer le statut d'un ticket de son périmètre, le commenter (Q24) et s'affecter un ticket non affecté de son équipe.
- Il ne voit pas la liste des conversations, ne répond jamais sur Telegram et ne crée pas de ticket.
- Il voit les fiches clients et participants comme tout utilisateur connecté (Q04).

### Q22 — Vue de la charge des agents

**Constat :** les superviseurs doivent voir qui est surchargé avant d'affecter.

**Décision :**
Oui, il faut une vue sur la charge des tâches des agents.

**Précisions (confirmées : « OK reco ») :**
- Écran « Charge de l'équipe » pour le superviseur (ses équipes) et l'administrateur (toutes).
- Une ligne par membre : conversations ouvertes affectées, tickets nouveaux, ouverts et en attente, dont urgents, dont en retard (Q23).
- Un clic ouvre la liste filtrée correspondante. L'écran permet d'affecter un ticket non affecté à un membre.
- Agents et intervenants voient leur propre charge (« Mes tâches ») sur le tableau de bord.

### Q23 — Échéance des tickets

**Constat :** sans date, impossible de savoir qu'une tâche est en retard, ni d'arbitrer la charge.

**Recommandation :** date d'échéance facultative sur le ticket (`tickets.due_at`). Un ticket est « en retard » si l'échéance est passée et que son statut n'est ni résolu ni fermé. Tri et filtre « En retard » dans la liste.

**Décision :**
OK reco

### Q24 — Commentaires internes sur un ticket

**Constat :** un intervenant n'a pas de conversation où écrire une note interne. Il doit pourtant rendre compte (« routeur remplacé »). Les notes internes actuelles sont des messages d'une conversation.

**Recommandation :** fil de commentaires internes sur le ticket (nouvelle table `ticket_comments`), jamais envoyés à Telegram, visibles par tous ceux qui voient le ticket, historisés (F18).

**Décision :**
OK reco

### Q25 — Ticket de suivi confié à un manager ou à une autre équipe

**Constat :** un agent relation client doit pouvoir signaler un besoin sous forme de ticket et le confier à un manager, à un administrateur ou à une autre équipe. Exemples : « tel client n'a plus de comptes pubs, il faut lui livrer », « tel client attend sa livraison ». Deux règles actuelles l'empêchent :
- R16 : l'agent affecté doit appartenir à l'équipe choisie ;
- R17 : le périmètre d'un agent se limite à ses équipes, il perdrait donc de vue le ticket qu'il vient de créer.

**Décision :**
Oui : les relations clients peuvent affecter un rapport ou un suivi sous forme de ticket aux admins et managers.

**Précisions (confirmées : « OK reco ») :**
- À la création, quiconque peut créer un ticket choisit **n'importe quelle équipe**, et éventuellement un membre de cette équipe (R16 reste vraie : la personne doit appartenir à l'équipe choisie). Un manager ou un administrateur est donc désigné via l'équipe dont il est membre.
- Le **demandeur** (`tickets.created_by`) est affiché sur le ticket et garde le ticket dans son périmètre pour le suivre et le commenter : R17 devient « équipe de l'utilisateur, ou affecté à l'utilisateur, ou créé par l'utilisateur ».
- Après création, réaffecter reste réservé au superviseur et à l'administrateur (R17 inchangée).
- Filtre « Mes demandes » dans la liste des tickets, et notification au demandeur quand son ticket change de statut.
- Pas de « type de ticket » en V1 : les tags (`livraison`, `suivi client`…) suffisent.

---

## Questions issues du socle d'architecture

Relevées le 17 décembre 2026 pendant la rédaction du [socle d'architecture](../_bmad-output/initiative-sav-v1/arch-spine-sav/arch-spine-sav.md) de l'initiative. Le socle détaille chaque décision (`AD-n`) ; ce fichier en garde la trace.

### Q26 — Outils de vérification : kit de démarrage ou CI

**Constat :** le kit officiel Laravel Vue (Q06), lu le 17 décembre 2026, livre PHPUnit et `vite-plus` (`vp check`). Le doc 05 §13 et la vérification automatique imposent Pest et ESLint.

**Recommandation :** garder Pest et ESLint, comme décidé en Q08, et les ajouter au projet dans la story 1.1. Ne pas modifier la CI.

**Décision :**
OK reco

### Q27 — Envoi incertain après l'arrêt d'un worker

**Constat :** si le worker s'arrête entre l'appel à Telegram et l'enregistrement du résultat, l'application ne sait pas si le message est parti. Le renvoyer peut créer un doublon chez le client ; ne pas le renvoyer peut le perdre. Le doc 06 teste ce cas sans fixer le résultat attendu.

**Recommandation :** « au plus une fois ». Avant l'appel, l'application enregistre `messages.send_attempted_at`. Un envoi repris avec cette date déjà renseignée n'est pas renvoyé : le message passe en échec avec « Envoi incertain : vérifiez dans Telegram avant de réessayer ». L'agent relance avec « Réessayer ».

**Décision :**
OK reco

### Q28 — Décisions techniques transverses

**Constat :** plusieurs choix techniques ne sont fixés nulle part et pourraient être faits différemment par chaque lot : calcul du périmètre, contenu des événements temps réel, ordre des envois, files, identifiants, historique.

**Recommandation (détail : socle d'architecture, AD-2 à AD-14) :**
- Un seul calcul du périmètre par type d'élément (`visibleTo`), utilisé par les listes, les compteurs, les policies, les canaux temps réel et les notifications. L'intervenant voit un message s'il est lié à un ticket de son périmètre.
- Événements de domaine publiés après la validation de la transaction ; les notifications et la diffusion temps réel les écoutent.
- Événements temps réel « minces » (type et identifiant seulement) ; le navigateur recharge les données par Inertia, sous contrôle des droits. Actualisation toutes les 30 secondes quand la connexion temps réel est perdue.
- Un client HTTP Telegram unique, sans SDK tiers, qui ne laisse jamais le token dans une erreur ou un journal.
- Trois files Redis : `telegram-outbound`, `telegram-inbound`, `default`.
- Envoi par chat, dans l'ordre d'écriture ; réception idempotente, sous verrou par chat.
- Identifiants entiers en base et dans les URL ; segments d'URL en français, comme la maquette.
- Statuts et priorités exportés de PHP vers TypeScript par une commande, contrôlée par la CI.
- Historique écrit dans la même transaction que l'action, jamais modifiable ; module `app/Domain/Activity`.
- Pièces jointes sur un disque privé ; compteurs du tableau de bord calculés par requête, pas stockés.

**Décision :**
OK reco

### Q29 — Moment où un ticket devient « en retard »

**Constat :** l'échéance est une date (Q23). Entre l'UTC et l'heure de Madagascar (UTC+3), un ticket pourrait passer « en retard » à 3 h du matin ou à minuit selon le calcul.

**Recommandation :** un ticket devient en retard le lendemain de son échéance, à 00:00 dans le fuseau d'affichage (`APP_DISPLAY_TIMEZONE`). La liste, le tableau de bord et la charge de l'équipe utilisent le même calcul.

**Décision :**
OK reco

## Questions issues de la story 1.1

### Q30 — Formats courts des dates

**Constat :** EXPERIENCE.md donne les formats « 09:41 », « Hier », « Lun. », puis « 12 déc. », sans fixer où s'arrête chaque format ni le sort de l'année. Le code de la story 1.1 (`resources/js/lib/dates.ts`) a dû choisir.

**Recommandation :** reprendre la lecture actuelle du code, jours comptés dans le fuseau d'affichage : le jour même, l'heure (« 13:00 ») ; la veille, « Hier » ; de 2 à 6 jours calendaires avant, le jour de la semaine abrégé (« Jeu. ») ; plus ancien, le jour et le mois abrégé (« 12 déc. »), sans l'année. La date complète s'affiche au survol.

**Décision :**
OK reco

### Q31 — Politique de mot de passe

**Constat :** aucun document ne fixe la longueur ni la composition des mots de passe. Le code de la story 1.1 applique la règle par défaut du kit, sans la vérification en ligne des fuites (appel à un service externe).

**Recommandation :** en production, au moins 12 caractères avec majuscules et minuscules, lettres, chiffres et symboles, sans vérification en ligne des fuites ; en développement, 8 caractères minimum. La règle s'applique à `sav:create-admin` et, plus tard, aux mots de passe générés par un administrateur (Q05).

**Décision :**
OK reco

### Q32 — Création du premier administrateur

**Constat :** F01 et Q05 prévoient des comptes créés par un administrateur, mais rien ne dit comment naît le premier, et INV-4 interdit tout compte ou mot de passe par défaut.

**Recommandation :** la commande interactive `php artisan sav:create-admin` demande le nom, l'adresse e-mail et le mot de passe (saisi deux fois, masqué), puis crée un administrateur actif. Aucun compte par défaut n'existe dans le code, les seeders ou les journaux (INV-4).

**Décision :**
OK reco

## Questions issues de la story 1.2

### Q33 — Désactivation de son propre compte et dernier administrateur

**Constat :** F02 et R30 décrivent la désactivation d'un compte, mais aucun document ne dit si un administrateur peut désactiver son propre compte, se retirer le rôle administrateur, ou désactiver ou rétrograder le dernier administrateur actif. Sans règle, l'application pourrait se retrouver sans aucun compte capable de gérer les utilisateurs, et seule la commande `sav:create-admin` permettrait d'en recréer un. Le code de la story 1.2 a dû choisir.

**Recommandation :** l'application garde toujours au moins un administrateur actif (compte actif dont le rôle porte la permission de gérer les utilisateurs), et un administrateur ne coupe pas lui-même son accès :

| Action | Résultat | Message sous le champ |
|---|---|---|
| Un administrateur désactive son propre compte | Refusé, rien ne change | « Vous ne pouvez pas désactiver votre propre compte. » |
| Un administrateur se retire son propre rôle d'administrateur | Refusé, rien ne change | « Vous ne pouvez pas retirer votre propre rôle d'administrateur. » |
| Désactiver ou rétrograder le dernier administrateur actif | Refusé, rien ne change | « Impossible : l'application doit garder au moins un administrateur actif. » |
| Désactiver ou rétrograder un administrateur alors qu'un autre reste actif | Accepté | — |

Les administrateurs désactivés ne comptent pas. Les vérifications se font dans la transaction de l'action, avec un verrou sur les administrateurs actifs, pour qu'aucune action simultanée ne les contourne. Le bouton « Désactiver » n'est pas affiché sur sa propre ligne.

**Décision :**
OK reco

## Questions issues du découpage du Lot 2

Relevées le 18 décembre 2026 pendant le découpage de l'epic « Réception Telegram » en stories (`_bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/`). En attendant la décision, les stories suivent la recommandation.

### Q34 — Bot retiré d'un chat et messages de service

**Constat :** docs/06 teste « Bot retiré d'un groupe » sans dire le résultat attendu. Telegram signale aussi, par des messages de service, les arrivées et départs de membres, le changement de titre, l'épinglage ou la migration d'un groupe en supergroupe (nouvel identifiant de chat). `telegram_chat_members` prévoit `status`, `joined_at` et `left_at`, mais aucune règle ne dit quand les remplir ni si ces événements apparaissent dans la conversation.

**Recommandation :**
- Quand le bot quitte un chat, en est exclu ou y revient (update `my_chat_member`), l'application enregistre son statut et sa date de départ dans les membres du chat. La conversation, son statut et ses messages ne changent pas ; l'envoi d'une réponse échouera alors avec l'erreur de Telegram (R10).
- Les arrivées et départs de membres mettent à jour `telegram_chat_members` (statut, `joined_at`, `left_at`), sans créer de message, sans changer les non-lus ni rouvrir la conversation.
- Les autres messages de service (changement de titre, épinglage, création ou renommage de sujet) ne créent pas de message ; ils actualisent seulement le titre du chat ou le nom du sujet (Q36).
- Un groupe migré en supergroupe donne un nouveau chat et une nouvelle conversation, sans rapprochement avec l'ancienne en V1.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q34), dans docs/01 (F05), docs/02 (R07, R08), docs/04 (`telegram_chat_members`), docs/05 §4 et docs/06 §2, précisée par Q39, et suivie par la story 2.3. Elle reste à confirmer.

### Q35 — Message modifié : effets et original inconnu

**Constat :** R13 demande de mettre à jour un message modifié sans en créer un nouveau, mais ne dit pas si la modification compte comme un nouveau message (non-lus R27, réouverture R25). Elle ne couvre pas non plus un message modifié dont l'original est inconnu, par exemple antérieur à la mise en service (R06). Le socle d'architecture (AD-9, Open questions) renvoie ce point au Lot 2.

**Recommandation :**
- Une modification d'un message enregistré met à jour son contenu et sa date de modification ; elle ne change ni les non-lus ni le statut de la conversation.
- Un message modifié dont l'original est inconnu est enregistré comme un message entrant, avec sa date Telegram d'origine et sa date de modification ; il compte comme un message entrant (non-lus, réouverture).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q35), dans docs/02 (R13), docs/04 (`messages.edited_at`), docs/05 §4, docs/06 §2 et le socle d'architecture (AD-9), précisée par Q40, et suivie par la story 2.4. Elle reste à confirmer.

### Q36 — Nom des sujets d'un groupe à sujets

**Constat :** docs/03 §3.2 et EXPERIENCE.md demandent d'afficher le sujet concerné (« # Livraisons »). La table `conversations` ne garde que `telegram_message_thread_id` : aucune colonne ne porte le nom du sujet. Telegram ne fournit ce nom que dans certains updates (création ou renommage du sujet, message cité de création du sujet).

**Recommandation :** ajouter à `conversations` une colonne nullable `topic_name`, remplie et actualisée quand un update fournit le nom du sujet. Si le nom n'est pas connu, l'affichage de repli (par exemple « Sujet n° 12 ») est fixé par l'epic Conversations.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q36), dans docs/01 (F05) et docs/04 (`conversations.topic_name`), précisée par Q39, et suivie par la story 2.3. Elle reste à confirmer.

## Questions issues de la story 2.1

Relevées le 18 décembre 2026 pendant le plan de la story « L'administrateur enregistre un bot Telegram et voit s'il est opérationnel » (`_bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/`). En attendant la décision, la story suit la recommandation.

### Q37 — Bots : adresse du webhook, secret et état

**Constat :** docs/05 §9 prévoit une URL et un secret webhook dans la configuration, alors que docs/04 donne un `webhook_secret` à chaque bot. Telegram refuse `setWebhook` quand l'adresse n'est pas en HTTPS, ce qui est le cas en développement. docs/04 ne prévoit ni date d'enregistrement du token ni colonne pour le résultat de « Vérifier la connexion ».

**Recommandation :**
1. La configuration ne porte que l'adresse publique de base, `TELEGRAM_WEBHOOK_BASE_URL` (vide : `APP_URL`). Le webhook de chaque bot est `{base}/webhooks/telegram/{identifiant du bot}`.
2. Chaque bot a son propre secret aléatoire de 64 caractères, régénéré à chaque déclaration, chiffré, enregistré seulement quand Telegram a accepté la déclaration, et jamais en configuration.
3. Si Telegram refuse `setWebhook` (pas de HTTPS en développement) ou ne peut pas être joint, le bot ou son nouveau token est quand même enregistré et l'écran affiche « Webhook non configuré ». En développement, les messages arrivent alors par `telegram:poll` (story 2.2). Soumettre à nouveau le même token déclare de nouveau le webhook.
4. Si Telegram ne peut pas être joint pendant la vérification du token, rien n'est enregistré et « Telegram n'a pas pu être joint. Réessayez. » s'affiche sous le champ.
5. `telegram_bots` reçoit `token_registered_at`, `status_checked_at` et `webhook_last_error_at` (nullable) ; `webhook_secret` est nullable tant qu'aucun webhook n'a été accepté.
6. Quatre états : « Connecté · webhook actif », « Webhook non joignable depuis Telegram » (suit `last_error_date` de Telegram, qui reste renseigné jusqu'à la prochaine déclaration acceptée), « Token refusé par Telegram » et « Webhook non configuré ».

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est déjà inscrite, avec le renvoi (Q37), dans docs/04 (`telegram_bots` : colonnes et états) et docs/05 §9 (configuration du webhook), et suivie par la story 2.1. Elle reste à confirmer.

## Questions issues de la story 2.2

Relevées le 18 décembre 2026 pendant le plan de la story « Un message privé envoyé au bot arrive une seule fois dans l'équipe par défaut » (`_bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/`). En attendant la décision, la story suit la recommandation.

### Q38 — Messages privés entrants : clé de message, messages sans texte, fil

**Constat :** docs/04 demande « une contrainte d'unicité adaptée pour les messages Telegram d'un même chat » sans la définir ; avec des sujets, une clé (conversation, message) ne tiendrait pas par chat. Aucune règle ne dit non plus comment enregistrer un message privé sans texte (autocollant, photo) avant la story des fichiers, ni où va un message privé qui porte un `message_thread_id`. Enfin, le verrou par chat de l'AD-9 (`WithoutOverlapping`) relâche le job à chaque contention et consomme une des 3 tentatives.

**Recommandation :**
1. Un message porte `telegram_chat_id` (le chat de sa conversation) et est unique sur (`telegram_chat_id`, `telegram_message_id`) ; les valeurs nulles (notes internes, réponses en attente) restent distinctes.
2. Un message privé sans texte est enregistré avec `message_type` = `unsupported` et un contenu nul, compté comme non lu, jusqu'à ce que la story 2.4 définisse les types de message (remplacé par Q40).
3. Un message privé qui porte un `message_thread_id` va dans l'unique conversation du chat (fil nul).
4. Le verrou par chat est `Cache::lock("telegram:chat:{bot}:{chat}")->block()`, pas `WithoutOverlapping`.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est déjà inscrite, avec le renvoi (Q38), dans docs/04 (`messages`) et dans le socle d'architecture (AD-9), et suivie par la story 2.2. Elle reste à confirmer.

## Questions issues de la story 2.3

Relevées le 18 décembre 2026 pendant le plan de la story « Les messages de groupe et de sujet arrivent dans la bonne conversation avec leur auteur » (`_bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/`). En attendant la décision, la story suit la recommandation.

### Q39 — Groupes : sujet d'un message, membres du chat, messages de service

**Constat :** Q34 et Q36 disent quoi tenir à jour, pas comment le reconnaître. Telegram met un `message_thread_id` aussi sur les réponses d'un supergroupe sans sujets, et un message du sujet « Général » n'en porte pas. Le nom d'un sujet n'arrive qu'à sa création, à son renommage, ou dans le message de création que Telegram cite dans les messages du sujet ; ce message cité garde le nom d'origine. `telegram_chat_members.status` n'a pas de valeurs définies, ni de règle pour `joined_at` et `left_at`, ni pour un membre qui écrit sans que son arrivée ait été vue (les messages d'arrivée peuvent être masqués). Enfin, aucune liste ne dit ce qu'est un message de service.

**Recommandation :**
1. Un message appartient à un sujet seulement si son chat est un forum (`is_forum`) et que Telegram le marque comme message de sujet (`is_topic_message`). Sinon son `message_thread_id` est ignoré et il va dans la conversation du groupe sans sujet (sujet « Général », fils de réponses d'un supergroupe ordinaire).
2. La création ou le renommage d'un sujet retrouve ou crée la conversation de ce sujet (équipe par défaut du bot, ouverte, priorité normale, sans non-lus ni dernier message) et y enregistre le nom (Q36). Le nom lu dans le message de création cité ne remplit qu'un nom encore inconnu. Le renommage du sujet « Général » n'est pas enregistré.
3. `telegram_chat_members.status` reprend les statuts Telegram : `creator`, `administrator`, `member`, `restricted`, `left`, `kicked`. Un membre est absent s'il est parti, exclu, ou restreint sans être membre : `left_at` reçoit alors la date Telegram de l'événement ; elle est vide tant qu'il est présent. `joined_at` reçoit la date de l'événement qui le rend présent, au premier signalement ou après une absence ; un passage entre statuts présents (membre promu administrateur) ne la change pas. Un événement plus ancien que la dernière date connue de la ligne ne change rien, qu'il arrive tard ou dans le désordre. Un message de service d'arrivée (`new_chat_members`) donne le statut `member`, un message de service de départ (`left_chat_member`) le statut `left`, même si un administrateur a retiré le membre ; l'auteur (`from`) d'un message de service n'est pas enregistré comme membre. À date égale, un statut déduit d'un message de service ne remplace pas un statut enregistré par `my_chat_member` ou `chat_member`, plus précis (le bot ajouté comme administrateur, un bannissement) ; l'inverse s'applique.
4. Les updates `my_chat_member` (le bot) et `chat_member` (les autres membres) suivent la règle 3, y compris dans une discussion privée (un utilisateur qui bloque le bot le rend `kicked`). Dans un canal, ils sont ignorés (Q11), de même qu'un chat de type inconnu ou absent, comme pour un message. L'application demande explicitement ces types à Telegram (`allowed_updates` : `message`, `edited_message`, `my_chat_member`, `chat_member`), car `chat_member` n'est pas livré par défaut ; Telegram ne le livre que pour les chats où le bot est administrateur. Les autres membres sont donc suivis par leurs messages et par les messages de service d'arrivée et de départ ; un bot déjà enregistré redéclare son webhook à « Vérifier la connexion ».
5. Un participant qui écrit dans un groupe devient membre (`member`, `joined_at` vide) s'il n'en a pas encore la ligne. S'il était absent et que son message est postérieur à son départ, il redevient `member`, avec `left_at` et `joined_at` vides.
6. Les messages de service sont reconnus par une liste fermée de champs Telegram, tenue dans le code et complétée quand Telegram ajoute un champ de service (arrivées et départs, titre, photo, épinglage, création du groupe, migration, minuterie de suppression, sujets, appels vidéo, accès accordé au bot, boosts, fond d'écran, concours, paiements, cadeaux, partages d'utilisateur ou de chat, listes de tâches), dans tous les types de chats, y compris privés. Ils ne créent jamais de message et ne changent ni les non-lus ni le statut. Un message qui porte du texte reste un message, même avec un champ de service. Un message qui n'est ni du texte ni de service reste `unsupported` (Q38) jusqu'à la story 2.4 (remplacé par Q40).
7. Un participant garde sa langue (`language_code`) quand un update ne la fournit pas ; son nom et son nom d'utilisateur suivent toujours Telegram (R08).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q39), dans docs/01 (F05), docs/02 (R07, R08), docs/04 (`telegram_participants`, `telegram_chat_members`, `conversations`), docs/05 §4, docs/06 §2 et le socle d'architecture (AD-9), et suivie par la story 2.3. Elle reste à confirmer. Les recommandations de Q34 et Q36 y sont reportées en même temps.

## Questions issues de la story 2.4

Relevées le 18 décembre 2026 pendant le plan de la story « Les messages modifiés et les fichiers reçus restent rattachés au bon message, sans doublon » (`_bmad-output/initiative-sav-v1/tickets/epic-reception-telegram/`). En attendant la décision, la story suit la recommandation.

### Q40 — Types de message, fichiers reçus et modifications

**Constat :** Q38 laisse `message_type` à `text` ou `unsupported` « jusqu'à ce que la story 2.4 définisse les types de message », sans liste. docs/04 prévoit une table `attachments` mais ne dit pas quels messages en reçoivent une, ni quoi garder d'une photo, que Telegram envoie en plusieurs tailles. R13 et Q35 disent qu'une modification met à jour le message, sans dire ce qui change (texte, légende, type, fichier), ni quoi faire d'une modification plus ancienne que celle déjà enregistrée (update rejoué ou arrivé dans le désordre).

**Recommandation :**
1. Le type d'un message est une liste fermée, tenue dans une enum exportée au frontend (AD-11) : `text`, `photo`, `document`, `video`, `audio`, `voice` (message vocal), `video_note` (message vidéo rond), `animation` (GIF), `sticker`, `location`, `venue`, `contact`, `poll`, `dice`, et `unsupported` pour tout autre contenu (jeu, story, facture…). Telegram joint aussi `document` à une animation et `location` à un lieu : l'animation et le lieu l'emportent. Elle remplace la règle transitoire de Q38 §2.
2. Le contenu d'un message est son texte, sinon sa légende, sinon vide.
3. Un message de type `photo`, `document`, `video`, `audio`, `voice`, `video_note`, `animation` ou `sticker` reçoit au plus une pièce jointe, au statut `pending`, avec l'identifiant de fichier Telegram et, quand Telegram les fournit, le nom, le type MIME et la taille ; rien n'est inventé. D'une photo, seule la plus grande taille (largeur × hauteur) est gardée. Un message de type fichier sans identifiant de fichier exploitable est enregistré avec son type mais sans pièce jointe ; pour une photo, on retient la plus grande surface, et à surface égale la dernière taille ; seules les valeurs de type chaîne ou entier sont conservées pour le nom, le type MIME et la taille. À la réception, rien n'est téléchargé : le téléchargement, le stockage privé, la limite de 20 Mo et l'affichage relèvent du Lot 3 (R29, F19).
4. Une modification d'un message enregistré remplace seulement son contenu (nouveau texte ou nouvelle légende, vide si la légende est retirée) et sa date de modification. Le type, les pièces jointes, la date d'origine et le contenu brut enregistré du message ne changent pas ; la conversation non plus (Q35). Une modification dont la date est antérieure à la date de modification enregistrée ne change rien ; une modification de même date est appliquée (le dernier update traité l'emporte, les dates Telegram étant à la seconde).
5. Une modification qui porte un message de service ne change rien ; l'update est marqué traité.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q40), dans docs/01 (F04, F19), docs/02 (R13, R29), docs/04 (`messages`, `attachments`), docs/05 §4 et docs/06 §2, et suivie par la story 2.4. Elle reste à confirmer.

## Questions issues du découpage du Lot 3

Relevées le 18 décembre 2026 pendant le découpage de l'epic « Conversations » en stories (`_bmad-output/initiative-sav-v1/tickets/epic-conversations/`). En attendant la décision, les stories suivent la recommandation.

### Q41 — Réponses : relance, refus de Telegram, message cité, conversation fermée

**Constat :** F07, R10 et Q27 fixent les statuts d'une réponse, mais pas ce que fait « Réessayer » (même message ou nouveau message, qui peut relancer), ni le texte de « l'indication exploitable » quand Telegram refuse l'envoi (Telegram répond en anglais). Telegram refuse aussi un texte de plus de 4 096 caractères, et une réponse à un message qu'il ne trouve plus. Enfin, R25 ne dit pas si une réponse ou une note rouvre une conversation fermée, ni docs/04 si une réponse change la date du dernier message.

**Recommandation :**
1. « Réessayer » remet le même message en `pending` : la date de tentative (`send_attempted_at`) et l'erreur sont effacées ; le texte, l'auteur et la date d'enregistrement ne changent pas. Le message repart par la file d'envoi du chat. Tout utilisateur qui peut répondre dans la conversation peut relancer ; la relance est inscrite à l'historique (F18).
2. Un refus de Telegram s'affiche en français sous le message : bot bloqué par la personne ou retiré du groupe (erreur 403) : « Le bot ne peut plus écrire dans cette discussion. » ; discussion introuvable : « Discussion introuvable sur Telegram. » ; tout autre refus : « Telegram a refusé l'envoi : » suivi de la description donnée par Telegram. `error_message` garde la description d'origine.
3. Une réponse vide ou de plus de 4 096 caractères est refusée avant tout enregistrement, avec un message sous le champ ; aucun découpage automatique.
4. L'agent peut répondre à un message précis de la conversation s'il porte un identifiant Telegram (message entrant ou réponse envoyée). Si Telegram ne trouve plus ce message, la réponse part sans citation ; le lien reste enregistré dans l'application (R14).
5. Une réponse ou une note dans une conversation fermée ne la rouvre pas : seul un message entrant la rouvre (R25) ; l'agent peut la rouvrir lui-même.
6. Une réponse remet les non-lus à zéro (R27) et met la date du dernier message à sa date d'enregistrement. Une note ne change ni les non-lus, ni la date du dernier message, ni le statut.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q41), dans docs/01 (F07), docs/02 (R10, R14, R25, R27), docs/04 (`conversations.last_message_at`, `messages.error_message`), docs/05 §5 et docs/06 §2, et suivie par les stories 3.2 et 3.3. Elle reste à confirmer.

### Q42 — Pièces jointes : aperçu, échec de récupération et envoi

**Constat :** F19 et R29 fixent la limite de 20 Mo et les familles de types envoyables, sans liste exacte. La maquette montre un aperçu des images dans le fil, alors que le socle (AD-13) sert toujours le fichier en téléchargement. Aucune règle ne dit ce qui s'affiche quand la récupération d'un fichier échoue (statut `failed`), combien de fichiers porte une réponse, ce que devient le texte saisi avec un fichier, comment le fichier part (photo ou document), si une note interne peut porter un fichier, ni comment afficher un message sans texte ni fichier (position, contact, sondage, contenu non pris en charge).

**Recommandation :**
1. Les images JPEG, PNG, WebP et GIF, reçues ou envoyées, s'affichent en aperçu dans le fil, servies par la même route contrôlée que le téléchargement (affichage en ligne pour ces seuls types). Tout autre fichier s'affiche en carte (nom, type, taille) avec « Télécharger ». Aucune URL publique (R19).
2. La récupération d'un fichier reçu est tentée 3 fois au plus ; ensuite la pièce jointe passe `failed` et la carte affiche « Le fichier n'a pas pu être récupéré. », sans bloquer la conversation et sans relance manuelle en V1. Un fichier annoncé à plus de 20 Mo passe `too_large` sans téléchargement (R29).
3. Types envoyables, vérifiés sur le contenu du fichier et pas seulement sur son extension : images JPEG, PNG, WebP et GIF ; PDF ; documents Word, Excel, PowerPoint et OpenDocument, texte et CSV ; audio MP3, M4A et OGG ; vidéo MP4 et MOV. Tout autre type est refusé avant l'envoi avec « Ce type de fichier n'est pas accepté. » ; au-delà de 20 Mo, avec « Le fichier dépasse 20 Mo. »
4. Une réponse porte au plus un fichier. Le texte saisi devient sa légende, limitée à 1 024 caractères (limite de Telegram). Les images JPEG, PNG et WebP de 10 Mo au plus partent comme photo ; tout autre fichier part comme document, avec son nom d'origine.
5. Un fichier envoyé est stocké sur le disque privé comme un fichier reçu et reste téléchargeable sous les mêmes droits.
6. Une note interne ne porte pas de fichier en V1.
7. Un message sans texte ni fichier affiche son type en toutes lettres (« Position », « Lieu », « Contact », « Sondage », « Dé ») avec « À consulter dans Telegram » ; un message de type `unsupported` affiche « Contenu non pris en charge. À consulter dans Telegram. » L'application n'extrait pas en V1 le détail de ces contenus.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q42), dans docs/01 (F19), docs/02 (R19, R29), docs/03 §3.2, docs/04 (`attachments`), docs/05 §10, docs/06 §2 et le socle d'architecture (AD-13), et suivie par les stories 3.1, 3.4 et 3.5. Elle reste à confirmer.

### Q43 — Liste et détail des conversations : tri, pagination, compteurs, nom affiché

**Constat :** docs/03 §3 dit quoi afficher dans la liste et le détail, sans fixer ce qu'est le « dernier message » (une note compte-t-elle ?), ni la pagination de l'historique d'une longue conversation (EXPERIENCE.md interdit le défilement infini), ni le compteur de l'entrée « Conversations » de la navigation, ni le nom affiché d'un participant sans nom ou d'un groupe sans titre. Q36 renvoie à l'epic Conversations le nom de repli d'un sujet inconnu. Enfin, R27 remet les non-lus à zéro quand « un utilisateur autorisé » ouvre la conversation, sans dire si un observateur compte.

**Recommandation :**
1. Le dernier message d'une conversation est son dernier message entrant ou sa dernière réponse ; une note ne compte pas (Q41). La liste est triée par date du dernier message, la plus récente en tête ; à date égale, les conversations avec non-lus d'abord (EXPERIENCE.md). Elle affiche 50 lignes par page.
2. Le détail affiche les 50 derniers messages, notes comprises ; « Afficher les messages précédents » charge les 50 d'avant.
3. L'entrée « Conversations » de la navigation affiche le nombre de conversations ouvertes du périmètre de l'utilisateur, comme la maquette.
4. Nom affiché d'une discussion privée : prénom et nom du participant, sinon son nom d'utilisateur (`@…`), sinon « Participant » suivi de son identifiant Telegram. Nom d'un groupe : titre du chat, sinon « Groupe » suivi de son identifiant Telegram. Un sujet dont le nom est inconnu s'affiche « Sujet n° » suivi de son identifiant de sujet (Q36).
5. Tout utilisateur qui peut voir la conversation remet ses non-lus à zéro en l'ouvrant, observateur compris (lecture littérale de R27 et Q12).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q43), dans docs/01 (F06), docs/02 (R27), docs/03 §3.1 et §3.2 et docs/04 (`conversations`), et suivie par la story 3.1. Elle reste à confirmer.

## Questions issues de la story 3.1

Relevées le 18 décembre 2026 pendant le plan de la story « L'agent retrouve ses conversations privées et de groupe et lit chaque fil dans l'ordre » (`_bmad-output/initiative-sav-v1/tickets/epic-conversations/`). En attendant la décision, la story suit la recommandation.

### Q44 — Boîte de conversations : ordre du fil, conversation sans message, aperçu, panneau de contexte, filtres

**Constat :** Q43 fixe le tri de la liste et la taille des pages, mais pas l'ordre des messages qui n'ont pas de date Telegram (note interne, réponse pas encore confirmée), ni la place dans la liste d'une conversation qui n'a encore aucun message (sujet créé sans message, Q39 §2). docs/03 demande le dernier message et un rappel du message cité, sans dire quoi montrer pour un message sans texte. Le panneau de contexte d'un groupe liste « les membres » sans dire lesquels (Q39 §3 distingue présents et absents), ni où apparaît le bot. EXPERIENCE.md prévoit des menus Équipe et Agent et des séparateurs de jour, sans fixer leur contenu.

**Recommandation :**
1. Le fil classe les messages par date Telegram ; un message sans date Telegram (note interne, réponse en attente) prend sa date d'enregistrement. À date égale, l'ordre d'enregistrement départage. Chaque message affiche cette même date.
2. Une conversation sans dernier message vient après toutes les autres, sans aperçu ni date.
3. L'aperçu du dernier message dans la liste et le rappel d'un message cité montrent le début du texte (100 caractères au plus, sur une ligne) ; pour un message sans texte, son type en toutes lettres (« Photo », « Position », « Non pris en charge »).
4. Le panneau de contexte d'un groupe affiche le bot (nom et `@nom d'utilisateur`), le sujet éventuel et les membres présents, c'est-à-dire sans date de départ (Q39 §3), triés par nom affiché ; le bot n'est pas répété parmi les membres. Le nom d'un membre ou de l'auteur d'un message entrant suit la règle de Q43 §4 ; l'auteur d'une réponse ou d'une note est le nom de l'utilisateur de l'application. Sans participant ou sans utilisateur connu, l'auteur s'affiche « Participant inconnu » (message entrant) ou « Utilisateur inconnu » (réponse ou note). Le bot s'affiche « nom · @nom d'utilisateur » quand les deux existent.
5. Le menu « Équipe » propose les équipes du périmètre de l'utilisateur (toutes avec l'accès global), le menu « Agent » les membres de ces équipes. Une valeur de filtre invalide dans l'URL est ignorée ; un filtre ne montre jamais une conversation hors du périmètre. Les membres désactivés restent proposés dans le menu « Agent » : ils peuvent encore porter des affectations passées. Une page demandée au-delà de la dernière renvoie à la dernière page, filtres et conversation ouverte conservés.
6. Les séparateurs de jour du fil affichent « Aujourd'hui », « Hier », sinon la date complète du jour (« jeudi 17 décembre 2026 »), jours comptés dans le fuseau d'affichage (R20).
7. Le fil remonte de 20 blocs de 50 messages au plus, soit 1 000 messages ; un nombre de blocs demandé plus grand est ramené à 20, sans erreur, et « Afficher les messages précédents » n'est plus proposé au plafond.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q44), dans docs/03 §3.1 et §3.2 et docs/04 (`messages`), et suivie par la story 3.1. Elle reste à confirmer.

## Questions issues de la story 3.2

Relevées le 18 décembre 2026 pendant le plan de la story « La réponse de l'agent part par Telegram et son statut dit si elle est arrivée » (`_bmad-output/initiative-sav-v1/tickets/epic-conversations/`). En attendant la décision, la story suit la recommandation.

### Q45 — Réponses : erreur réseau, échec après plusieurs essais, motif d'échec, textes du composeur

**Constat :** R10, R12, Q27 et Q41 fixent les statuts d'une réponse, l'envoi incertain et les refus de Telegram, mais pas ce qu'est une « erreur temporaire » (docs/05 §5). Une coupure réseau sans réponse de Telegram peut avoir laissé partir le message : la réessayer pourrait l'envoyer deux fois, ce que R10 interdit. Aucune règle ne donne non plus l'indication affichée quand les 3 nouvelles tentatives échouent, ni comment l'application retient le motif d'échec qui choisit l'indication française de Q41 §2. Les textes du composeur (erreurs sous le champ, citation, relance refusée, bannière de plusieurs échecs) ne sont fixés nulle part.

**Recommandation :**
1. Une erreur temporaire est réessayée 3 fois au plus (5 s, 30 s, 120 s) : Telegram répond par une erreur 5xx, ou la connexion à Telegram n'a pas pu s'établir (adresse introuvable, connexion refusée, délai de connexion dépassé). Dans ces cas, Telegram n'a rien accepté : la date de tentative est effacée avant la nouvelle tentative.
2. Toute autre erreur sans réponse exploitable de Telegram (délai de réponse dépassé, connexion coupée pendant l'échange, réponse illisible) laisse l'issue inconnue. La réponse passe en échec « Envoi incertain : vérifiez dans Telegram avant de réessayer », sans nouvel appel (R10, Q27).
3. Une limitation (429) ne compte pas comme une tentative. La réponse reste en attente, et aucun envoi du même bot ne part avant la fin du délai `retry_after` (5 s si Telegram n'en donne pas).
4. Si la troisième nouvelle tentative échoue, la réponse passe en échec avec « Telegram ne répond pas. Réessayez plus tard. » ; `error_message` garde la dernière description reçue.
5. Le motif d'échec est enregistré dans `messages.send_failure` : `bot_blocked` (erreur 403), `chat_not_found` (erreur 400 « chat not found »), `refused` (toute autre erreur 4xx sauf 429), `uncertain` (point 2) et `unreachable` (point 4). Il choisit l'indication française de Q41 §2 ou de ce fichier. `error_message` garde la description d'origine de Telegram ; elle est vide pour un envoi incertain.
6. Textes de l'interface :
   - réponse vide : « Saisissez une réponse. » ;
   - réponse trop longue : « La réponse ne doit pas dépasser 4 096 caractères. » ;
   - citation refusée : « Ce message ne peut pas être cité. » ;
   - relance d'une réponse qui n'est plus en échec : « Cette réponse n'est plus en échec. » ;
   - relance qui échoue sans motif lisible : « La relance a échoué. » ;
   - à partir de deux réponses en échec parmi les messages affichés, bannière en haut du fil : « {n} réponses n'ont pas été envoyées. Réessayez sous chaque réponse en échec. » ;
   - composeur : « Écrire une réponse à {nom}… », « Ctrl + Entrée pour envoyer », « Répondre à ce message », « Annuler la citation ».
7. Historique (F18) : `message.sent` à l'enregistrement de la réponse, `message.retried` à sa relance, avec l'auteur et la conversation, jamais le texte. Le résultat de Telegram se lit sur le message, pas dans l'historique.
8. Une réponse ne reste jamais « en attente » sans envoi à venir. Si le traitement d'envoi s'arrête définitivement (trop d'erreurs internes), les réponses en attente de la conversation passent en échec : « Envoi incertain » si une tentative avait commencé, « Telegram ne répond pas » sinon. Si l'envoi ne peut pas être mis en file après l'enregistrement de la réponse (Redis indisponible), la réponse passe en échec « Telegram ne répond pas » : l'agent la relance avec « Réessayer » au lieu de la saisir une seconde fois. Une réponse relancée après « Telegram ne répond pas » repart avec 3 nouvelles tentatives.
9. Point à confirmer : la limite de 4 096 caractères compte des caractères (points de code). Si Telegram compte autrement (unités UTF-16), un texte plein d'émojis peut passer le contrôle puis être refusé (« message is too long ») ; la réponse passe alors en échec « refusé » et l'agent raccourcit le texte.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q45), dans docs/01 (F07), docs/02 (R10), docs/03 §3.2, docs/04 (`messages`, `activity_logs`), docs/05 §5 et docs/06 §2, et suivie par la story 3.2. Elle reste à confirmer.

## Questions issues de la story 3.3

Relevées le 18 décembre 2026 pendant le plan de la story « L'agent ajoute des notes internes jamais envoyées et ferme, rouvre ou priorise la conversation » (`_bmad-output/initiative-sav-v1/tickets/epic-conversations/`). En attendant la décision, la story suit la recommandation.

### Q46 — Notes internes et statut des conversations : longueur, composeur, concurrence, effets de la fermeture

**Constat :** F08, R09, R17, R25 et Q41 disent qui ajoute une note, qui ferme, rouvre ou change la priorité, et qu'une note n'est jamais envoyée ni ne rouvre la conversation. Aucune règle ne fixe la longueur d'une note ni ses textes d'erreur, ni ce que deviennent le texte saisi et la citation quand l'agent passe de l'onglet « Répondre sur Telegram » à l'onglet « Note interne » : un texte qui suit l'agent d'un onglet à l'autre peut partir sur Telegram alors qu'il était écrit comme note. Rien ne dit non plus ce qui se passe quand deux utilisateurs changent en même temps le statut ou la priorité, ni quand la valeur demandée est déjà en place, ni si la fermeture touche les non-lus et les réponses en attente ou en échec, ni si la réouverture automatique par un message entrant entre à l'historique. Enfin, l'epic demande d'inscrire « la note » à l'historique, alors que docs/04 interdit d'y écrire le texte d'un message.

**Recommandation :**
1. Une note contient du texte seulement, 4 096 caractères au plus, comme une réponse. Une note vide ou faite d'espaces est refusée avec « Saisissez une note. » ; une note trop longue avec « La note ne doit pas dépasser 4 096 caractères. ». Une note ne cite pas de message et ne porte pas de fichier (Q42 §6).
2. Composeur : chaque onglet garde son propre texte ; passer d'un onglet à l'autre ne transporte jamais le texte saisi. « Répondre à ce message » ouvre l'onglet « Répondre sur Telegram ». L'onglet « Note interne » a un fond jaune, le placeholder « Note visible uniquement par l'équipe. Elle ne sera jamais envoyée sur Telegram. », l'aide « Ctrl + Entrée pour ajouter » et le bouton « Ajouter la note ». Hors des champs de saisie, `N` ouvre l'onglet note et `R` l'onglet réponse. Le composeur s'affiche si l'utilisateur peut répondre ou ajouter une note, avec les seuls onglets permis.
3. « Fermer », « Rouvrir » et le menu « Priorité » demandent une valeur précise (fermée, ouverte, ou l'une des quatre priorités), jamais une bascule. Une valeur déjà en place ne change rien et n'écrit aucune ligne d'historique. Si deux utilisateurs agissent en même temps, leurs demandes passent l'une après l'autre (verrou sur la conversation) : la dernière l'emporte, et chaque changement réel est inscrit avec la valeur qu'il remplace vraiment.
4. Fermer ne touche ni les non-lus, ni l'affectation, ni les réponses : une réponse en attente part toujours, une réponse en échec se relance toujours. Une conversation fermée reste utilisable : réponse et note y restent possibles, sans la rouvrir (Q41 §5). Une note ne change ni les non-lus, ni la date du dernier message, ni le statut ; le fil réaffiché après l'ajout remet les non-lus à zéro, comme toute ouverture (R27).
5. La réouverture automatique par un message entrant (R25) n'écrit pas de ligne d'historique en V1 : le message entrant en est la trace, et la réception du Lot 2 ne change pas.
6. Historique (F18) : `message.note_added` (sujet : la note ; détails : la conversation, jamais le texte), `conversation.closed`, `conversation.reopened` et `conversation.priority_changed` (sujet : la conversation ; détails : ancienne et nouvelle valeur), avec l'auteur et la date. « La note » inscrite à l'historique désigne la note comme sujet de la ligne, pas son texte.
7. Textes : après une fermeture, « Conversation fermée. Elle se rouvrira au prochain message du client. » ; après une réouverture, « Conversation rouverte. » (maquette). Aucun message après un changement de priorité, visible dans l'en-tête. Une valeur inconnue (requête forgée) est refusée sans rien modifier, avec « Statut inconnu. » ou « Priorité inconnue. ».

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q46), dans docs/01 (F06, F08), docs/02 (R09, R25), docs/03 §3.2, docs/04 (`messages`, `activity_logs`) et docs/06 §2, et suivie par la story 3.3. Elle reste à confirmer.

## Questions issues de la story 3.4

Relevées le 19 décembre 2026 pendant le plan de la story « Les fichiers reçus s'affichent dans le fil et se téléchargent seulement par les utilisateurs autorisés » (`_bmad-output/initiative-sav-v1/tickets/epic-conversations/`). En attendant la décision, la story suit la recommandation.

### Q47 — Fichiers reçus : lancement de la récupération, tentatives, type réel, stockage, téléchargement, textes

**Constat :** R19, R29, Q10 et Q42 fixent la limite de 20 Mo, les 3 tentatives, l'aperçu des images JPEG, PNG, WebP et GIF, et les textes « trop volumineux » et « non récupéré ». Aucune règle ne dit quand la récupération est lancée, ni ce que deviennent les pièces jointes déjà `pending` en base avant le Lot 3, ni si une limitation de Telegram (429) compte comme une tentative, ni où l'erreur d'un échec est conservée (docs/04 n'a pas de colonne pour elle). docs/05 §10 demande de vérifier le type et la taille « sur leur contenu », sans dire si le type enregistré est celui annoncé par Telegram ou celui du fichier reçu. Rien ne fixe non plus le dossier de stockage, la durée de conservation, le nom et le type du fichier téléchargé, l'accès de l'intervenant, les textes de la carte (type, taille, « Télécharger »), ni l'affichage du statut `unsupported`.

**Recommandation :**
1. Lancement : la récupération est mise dans la file `default` dès l'enregistrement de la pièce jointe, après validation de la transaction de réception (message reçu, ou message modifié dont l'original est inconnu). L'affichage du fil ne lance rien. Les pièces jointes restées `pending` (reçues avant le Lot 3, ou dont la mise en file a échoué) se récupèrent avec la commande `php artisan sav:fetch-pending-attachments`, à lancer une fois au déploiement du Lot 3 ; elle se relance sans risque, car elle ne touche que les pièces jointes encore `pending`.
2. Tentatives : 3 au total (Q42), la deuxième 10 s après la première, la troisième 60 s après la deuxième. Une limitation de Telegram (429) ne compte pas : la récupération attend le délai `retry_after` (5 s si Telegram n'en donne pas), comme l'envoi des réponses (Q45 §3). Après la troisième tentative en échec, la pièce jointe passe `failed`. La nouvelle colonne `attachments.error_message` garde la description de l'erreur, sans adresse, token, identifiant ni chemin de fichier Telegram. Elle n'est jamais affichée.
3. Taille : la limite est `ATTACHMENT_MAX_SIZE_MB` (20 par défaut ; 1 Mo = 1 048 576 octets). La pièce jointe passe `too_large`, sans fichier stocké, dans quatre cas : la taille annoncée par le message dépasse la limite (sans appel à `getFile`) ; la taille annoncée par `getFile` la dépasse ; Telegram répond « file is too big » ; le téléchargement la dépasse (lecture arrêtée). Si la taille téléchargée diffère de celle annoncée par `getFile`, la tentative échoue et sera retentée. La taille enregistrée est celle du fichier stocké.
4. Type : le type enregistré (`mime_type`) est lu dans le contenu du fichier stocké, jamais dans son nom ni dans l'annonce de Telegram ; sans type reconnu, il vaut `application/octet-stream`. Seuls les contenus reconnus comme JPEG, PNG, WebP ou GIF s'affichent en aperçu. Tout autre contenu, SVG et HTML compris, se télécharge seulement.
5. Stockage : disque privé `attachments`, dans le dossier réglé par `ATTACHMENT_STORAGE_PATH` (vide : `storage/app/attachments`), hors du dossier public et jamais servi directement par le serveur web. Chemin `{année}/{mois}/{uuid}`, sans nom d'origine ni extension. En V1, aucun fichier n'est supprimé ni purgé : un fichier stocké reste aussi longtemps que son message. Seul le fichier écrit par une récupération en double est effacé aussitôt. La sauvegarde du disque relève du Lot 6 (docs/05 §11).
6. Téléchargement : `/pieces-jointes/{id}` sert le fichier en téléchargement. `/pieces-jointes/{id}/apercu` sert en ligne l'aperçu des seules images de l'aperçu, et tout autre fichier en téléchargement. Seul un utilisateur qui voit le message y accède (permission de voir les conversations et périmètre, R17). Sinon, la réponse est 404, la même que pour une pièce jointe non `stored` ou un fichier absent du disque. L'observateur télécharge les fichiers des conversations qu'il lit. L'intervenant reçoit 404 jusqu'au Lot 4, qui lui ouvre les messages liés à ses tickets (Q21). Le fichier téléchargé porte le nom d'origine nettoyé (sans chemin, caractères de contrôle ni guillemets), sinon « fichier-{id} » avec l'extension de son type. Il est servi en `application/octet-stream`, avec `X-Content-Type-Options: nosniff` et `Cache-Control: private, no-store`.
7. Affichage : une image de l'aperçu s'affiche en aperçu ; tout autre fichier stocké s'affiche en carte. L'aperçu et la carte montrent le nom (sinon « Fichier »), le type du message en toutes lettres (« Photo », « Document », « Message vocal »…), la taille (« 220 Ko », « 1,2 Mo ») et « Télécharger ». En attente : « Récupération du fichier… ». Trop volumineux : carte en pointillés « Fichier trop volumineux pour être récupéré (limite {n} Mo). », où {n} suit `ATTACHMENT_MAX_SIZE_MB`. En échec : « Le fichier n'a pas pu être récupéré. ». Aucun traitement n'attribue le statut `unsupported` en V1 ; s'il apparaît, la carte affiche « Fichier non pris en charge. À consulter dans Telegram. ». La légende s'affiche sous la pièce jointe. Un changement de statut apparaît au prochain chargement du fil ; la mise à jour en direct relève de la story 3.6.
8. Journaux : seulement l'identifiant interne de la pièce jointe. Jamais le contenu du fichier, l'identifiant ou le chemin de fichier Telegram, l'adresse de téléchargement ni le token.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q47), dans docs/01 (F19), docs/02 (R19, R29), docs/03 §3.2, docs/04 (`attachments`), docs/05 §7, §9 et §10 et docs/06 §2, et suivie par la story 3.4. Elle reste à confirmer.

## Questions issues de la story 3.5

Relevées le 19 décembre 2026 pendant le plan de la story « L'agent joint un fichier à sa réponse, dans les limites de taille et de type » (`_bmad-output/initiative-sav-v1/tickets/epic-conversations/`). En attendant la décision, la story suit la recommandation.

### Q48 — Fichiers envoyés : type réel, photo ou document, limites d'envoi, refus, textes du composeur

**Constat :** R29 et Q42 fixent la limite de 20 Mo, les familles de types envoyables, un seul fichier par réponse, la légende de 1 024 caractères, l'envoi en photo des images JPEG, PNG et WebP de 10 Mo au plus et le stockage privé du fichier envoyé. Aucune règle ne donne les types exacts tels que le contenu les révèle (plusieurs documents bureautiques ne se reconnaissent que comme une archive ZIP ou un document OLE générique), ni la valeur exacte de « 10 Mo » côté Telegram, ni les règles de dimensions que Telegram impose à une photo. Rien ne dit non plus si une réponse peut porter un fichier sans texte, dans quel ordre le fichier et la réponse sont enregistrés, ce que fait le serveur d'une requête plus grosse que ses réglages, si Telegram peut convertir un document (vidéo, GIF), quel identifiant Telegram est gardé, ce que devient un fichier refusé par Telegram ou disparu du disque avant l'envoi, combien de temps attendre Telegram pendant l'envoi d'un gros fichier (R10), ni les textes du composeur et le refus d'une note avec fichier.

**Recommandation :**
1. Enregistrement : une seule requête porte le texte, le fichier éventuel et la citation. Tout est vérifié avant d'enregistrer quoi que ce soit : droits (permission de répondre et périmètre, R17), un seul fichier, taille, type, longueur du texte. Le fichier est alors écrit sur le disque privé `attachments` (chemin `{année}/{mois}/{uuid}`, Q47 §5), puis la réponse `pending` et sa pièce jointe `stored` sont enregistrées dans une même transaction ; si cette transaction échoue, le fichier écrit est effacé. Une réponse peut porter un fichier sans texte ; sans fichier, le texte reste obligatoire (Q45 §6).
2. Taille : la limite est `ATTACHMENT_MAX_SIZE_MB` (20 par défaut ; 1 Mo = 1 048 576 octets), comme pour les fichiers reçus (Q47 §3). Le composeur refuse le fichier dès sa sélection ; le serveur revérifie la taille avant d'écrire le fichier. PHP accepte des requêtes de 25 Mo pour que le serveur réponde lui-même « Le fichier dépasse 20 Mo. » ; une requête plus grosse (forgée, le composeur l'ayant déjà refusée) reçoit une erreur 413 sans rien enregistrer. Le serveur web de production (Lot 6) accepte aussi 25 Mo par requête ; ces réglages suivent `ATTACHMENT_MAX_SIZE_MB` si elle change.
3. Type : lu dans le contenu du fichier (`finfo`), jamais dans son nom ni dans le type annoncé par le navigateur. Types acceptés : `image/jpeg`, `image/png`, `image/webp`, `image/gif` ; `application/pdf` ; Word, Excel et PowerPoint (`application/msword`, `application/vnd.ms-excel`, `application/vnd.ms-powerpoint`, `application/vnd.ms-office` et les trois types `application/vnd.openxmlformats-officedocument.*` du texte, du tableur et de la présentation) ; OpenDocument (`application/vnd.oasis.opendocument.text`, `.spreadsheet`, `.presentation`) ; `text/plain`, `text/csv` ; `audio/mpeg`, `audio/mp4`, `audio/x-m4a`, `audio/ogg` ; `video/mp4`, `video/quicktime`. Tout autre résultat est refusé avec « Ce type de fichier n'est pas accepté. », y compris une archive ZIP que le contrôle ne reconnaît pas comme document bureautique, un fichier vide, une page HTML, une image SVG et un exécutable, même renommé `.pdf`. Le type enregistré est celui lu dans le contenu. Le sélecteur de fichiers propose les extensions de ces types, à titre d'aide seulement.
4. Photo ou document : partent comme photo les images JPEG, PNG et WebP de 10 000 000 octets au plus (limite de 10 Mo de Telegram, comptée prudemment) dont les dimensions respectent les règles de Telegram (largeur + hauteur ≤ 10 000 pixels, rapport entre les côtés ≤ 20) ; le message prend le type « Photo ». Tout autre fichier part comme document, sous son nom d'origine nettoyé (Q47 §6), sans conversion par Telegram en vidéo ou en GIF ; le message prend le type « Document ». Le texte part en légende ; sans texte, pas de légende. La légende compte 1 024 caractères au plus, avec la même réserve que Q45 §9. Le sujet et la citation suivent les règles des réponses (Q41). Le nom envoyé porte toujours une extension cohérente avec le type réel : si l’extension du nom d’origine n’est pas l’une de celles du type lu dans le contenu, elle est remplacée par celle du type (un fichier texte nommé `facture.vbs` part sous le nom `facture.txt`), pour qu’un exécutable ou un script ne parte pas vers un client sous une extension de confiance. Compléments à la liste d’extensions connues du type : `csv` pour le texte brut (le contenu d’un CSV se lit comme du texte) et `doc`, `xls`, `ppt` pour les anciens fichiers Office.
5. Envoi : même file, même ordre par chat, mêmes statuts, mêmes nouvelles tentatives et même relance qu'une réponse texte (R10, Q45). Le fichier est relu sur le disque privé à chaque tentative, jamais par une adresse publique. Telegram dispose de 60 s pour répondre à l'envoi d'un fichier ; au-delà, l'issue est inconnue et la réponse passe en échec « Envoi incertain », sans nouvel appel (R10, Q27). Quand Telegram accepte l'envoi, la pièce jointe garde l'identifiant de fichier renvoyé (pour une photo, celui de la plus grande taille).
6. Refus et fichier absent : un refus de Telegram laisse la réponse en échec avec l'indication de Q41 §2 ; le fichier reste stocké et « Réessayer » le renvoie sans nouvelle sélection. Si le fichier n'est plus sur le disque au moment de l'envoi, la réponse passe en échec sans appel à Telegram, avec le motif `file_missing` et l'indication « Le fichier joint est introuvable. Joignez-le à une nouvelle réponse. ».
7. Note : une note ne porte jamais de fichier (Q42 §6). L'onglet « Note interne » n'affiche pas « Joindre » ; une note reçue avec un fichier est refusée avec « Une note ne peut pas porter de fichier. », sans rien enregistrer ni appeler Telegram.
8. Affichage : le fichier envoyé s'affiche dans le fil dès l'enregistrement, comme un fichier reçu (aperçu ou carte, Q47 §7), et se télécharge sous les mêmes droits (Q47 §6).
9. Historique et journaux : la réponse avec fichier écrit la même ligne `message.sent` qu'une réponse texte (auteur, conversation), sans nom ni contenu de fichier. Les journaux ne portent que des identifiants internes : jamais le contenu du fichier, son nom, la légende, l'identifiant de fichier Telegram ni le token (INV-4).
10. Textes du composeur : bouton « Joindre » avec la mention « 20 Mo maximum » (le nombre suit `ATTACHMENT_MAX_SIZE_MB`) ; le fichier choisi s'affiche avec son nom, sa taille et le bouton « Retirer le fichier ». Erreurs sous le champ : « Le fichier dépasse 20 Mo. », « Ce type de fichier n'est pas accepté. », « Joignez un seul fichier. », « La légende ne doit pas dépasser 1 024 caractères. », « Le fichier n'a pas pu être reçu. Réessayez. ». Le fichier choisi reste dans l'onglet réponse tant que l'enregistrement échoue, comme le texte (Q46 §2).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q48), dans docs/01 (F07, F19), docs/02 (R29), docs/03 §3.2, docs/04 (`messages`, `attachments`), docs/05 §5, §9 et §10 et docs/06 §2, et suivie par la story 3.5. Elle reste à confirmer.

## Questions issues de la story 3.6

Relevées le 19 décembre 2026 pendant le plan de la story « Les nouveaux messages et les statuts d'envoi apparaissent en direct, seulement chez les utilisateurs autorisés » (`_bmad-output/initiative-sav-v1/tickets/epic-conversations/`). En attendant la décision, la story suit la recommandation.

### Q49 — Temps réel : canaux, événements diffusés, rechargement, secours, désactivation

**Constat :** docs/05 §6, Q17, Q28 et R30 fixent Reverb, les quatre canaux privés, les événements « minces », le rechargement par Inertia, le secours toutes les 30 secondes et `SessionTerminated` à la désactivation. Aucune règle ne dit qui peut s'abonner à chaque canal en termes de permissions, quels événements partent sur quel canal ni sous quel nom, ce que l'interface recharge et à quel rythme, si un rechargement en direct remet les non-lus à zéro, quand afficher le bandeau « Connexion temps réel perdue », comment l'interface se reconnecte, ce que devient une connexion déjà ouverte après une désactivation, un changement de rôle ou un retrait d'équipe (Reverb ne sait pas fermer côté serveur la connexion d'un utilisateur), ni ce qui se passe si Reverb est arrêté au moment d'une action. Rien ne fixe non plus le service Reverb de développement, ses ports et ses variables.

**Recommandation :**
1. Canaux et abonnement : trois canaux privés en V1 (`team.{id}.tickets` vient avec le Lot 4). `user.{id}` : son seul titulaire. `conversation.{id}` : qui voit la conversation, c'est-à-dire la permission de voir les conversations et le périmètre R17, exactement comme la page de détail (même calcul `visibleTo`). `team.{id}.conversations` : qui a l'accès global aux conversations, ou la permission de voir les conversations et l'appartenance à l'équipe. Un compte désactivé, un utilisateur non connecté et l'intervenant (Q21) sont toujours refusés. L'autorisation vérifie une permission et le périmètre, jamais un nom de rôle. Une conversation inexistante est refusée comme une conversation hors périmètre.
2. Événements diffusés : chaque événement porte seulement son nom (`type`), l'identifiant de l'élément (`id`) et celui de sa conversation (`conversationId`) ; jamais de texte, de nom de participant, de nom ou de contenu de fichier, de token. Il part après la validation de la transaction de l'action (Q28) :
   - `message.received` (message entrant enregistré, y compris celui qui crée la conversation) : canal de la conversation et canal de son équipe ;
   - `message.send_confirmed` (Telegram a accepté une réponse) : canal de la conversation et canal de son équipe, car la liste montre la dernière réponse ;
   - `message.send_failed` (réponse en échec) : canal de la conversation ;
   - `message.note_added` (note ajoutée) : canal de la conversation et canal de son équipe ;
   - `conversation.closed`, `conversation.reopened`, `conversation.priority_changed` : canal de la conversation et canal de son équipe ;
   - `attachment.stored`, `attachment.failed` (fichier reçu stocké, trop volumineux ou non récupéré) : canal de la conversation ;
   - `session.terminated` (compte désactivé) : canal personnel du compte.
   Un événement destiné au canal d'équipe part aussi sur le canal personnel de l'agent affecté à la conversation, qui peut ne pas être membre de l'équipe. Les noms suivent ceux de l'historique quand l'action y est inscrite (`message.note_added`, `conversation.closed`…). Ne sont pas diffusés dans cette story : l'enregistrement d'une réponse et sa relance (les collègues la voient quand elle passe envoyée ou en échec), un message modifié et la remise à zéro des non-lus à l'ouverture, visibles au prochain rechargement.
3. Diffusion : immédiate, sans passer par une file, avec un délai de 2 secondes au plus vers Reverb. Si Reverb est arrêté ou ne répond pas, l'action n'est ni annulée ni mise en échec : l'échec est inscrit au journal avec le nom de l'événement et ses identifiants seulement, et le secours (point 6) rattrape l'écran.
4. Rechargement : l'interface recharge par Inertia, sous contrôle des droits, les seules données touchées : la liste et le compteur de navigation pour un événement d'équipe ou personnel ; le fil et l'en-tête de la conversation ouverte pour un événement de sa conversation. Les événements reçus en moins de 300 ms donnent un seul rechargement. Un rechargement n'interrompt jamais une saisie ou un envoi en cours. Il n'est pas une ouverture : les non-lus d'un message arrivé pendant la lecture restent comptés jusqu'à la prochaine ouverture de la conversation ou réponse (R27). Un utilisateur dont les droits ont changé reçoit au rechargement la réponse que lui donnent ses nouveaux droits (page « Vous n'avez pas accès à cette page. » ou 404).
5. Fil ouvert : un nouveau message en bas du fil le fait défiler jusqu'en bas si l'utilisateur y était déjà (à 80 pixels près) ; sinon le fil ne bouge pas et le bouton « Nouveaux messages ↓ » apparaît ; un clic fait défiler jusqu'au message le plus récent et masque le bouton, qui disparaît aussi quand l'utilisateur revient en bas. Une zone invisible annonce aux lecteurs d'écran « 1 nouveau message » ou « {n} nouveaux messages », sans leur contenu ; le chargement des messages précédents n'est pas annoncé.
6. Connexion perdue : quand la connexion temps réel n'est pas établie depuis 3 secondes (pas de bandeau furtif au chargement), le bandeau « Connexion temps réel perdue. Reconnexion… » s'affiche sous l'en-tête de toutes les pages connectées, sans bloquer les actions. Sur l'écran des conversations, la liste, le compteur et le fil ouverts se rechargent alors toutes les 30 secondes. La reconnexion est celle de la bibliothèque cliente, avec ses délais croissants ; au retour, le bandeau disparaît, le rechargement de secours s'arrête et un rechargement immédiat rattrape les événements manqués. Sans Reverb configuré, l'interface reste en mode secours.
7. Désactivation, rôle et équipe : à la désactivation d'un compte, `session.terminated` part sur son canal personnel ; l'interface quitte ses canaux et affiche la page de connexion avec « Votre compte a été désactivé. ». Tout abonnement demandé ensuite est refusé. Reverb ne permet pas de fermer côté serveur la connexion d'un utilisateur : un navigateur modifié qui ignorerait l'événement continuerait à recevoir des événements minces sur les canaux déjà accordés, sans aucun contenu, et chacun de ses rechargements est refusé (sessions fermées, R30). Un changement de rôle ou un retrait d'équipe ne coupe pas un abonnement déjà accordé ; seuls des identifiants peuvent encore arriver, et les rechargements suivent les nouveaux droits.
8. Développement : Reverb tourne dans le service `reverb` du Docker Compose, construit comme les workers (une seule instance, sans répartition par Redis), publié sur le port 8081 du poste. Les variables `REVERB_*` et `VITE_REVERB_*` sont dans `.env.example` sans valeur secrète ; la clé et le secret de développement sont générés au premier démarrage. Reverb ne journalise pas le contenu des messages qu'il relaie. Reverb en production derrière HTTPS relève du Lot 6.

13. Conversation sans équipe : une conversation encore sans équipe (E03-REQ-57) n’a que son propre canal ; pour que la boîte des utilisateurs à accès global se mette à jour en direct tant qu’elle attend d’être routée, un quatrième canal privé `conversations.unrouted` leur diffuse les mêmes événements `{type, id, conversationId}` (autorisé par la permission d’accès global, compte actif, jamais par un nom de rôle). Précisions de la revue : les connexions Reverb n’acceptent aucun message émis par les clients (`accept_client_events_from = none`) ; un identifiant de canal non numérique est refusé en 403 sans erreur serveur.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q49), dans docs/01 (F01, F06), docs/02 (R17, R27, R30), docs/03 §3.2, docs/05 §6, §7 et §9 et docs/06 §1, §2 et §3, et suivie par la story 3.6. Elle reste à confirmer.

## Questions issues du découpage du Lot 4

Relevées le 19 décembre 2026 pendant le découpage de l'epic « Tickets et clients » en stories (`_bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/`). En attendant la décision, les stories suivent la recommandation.

### Q50 — Fiches clients et identités Telegram : saisie, liaison, liste, fiches

**Constat :** F12, R08 et docs/03 §5 disent quoi afficher sur une fiche client et une fiche participant, sans fixer les champs obligatoires et leurs limites, la façon de choisir la fiche à lier, si une identité peut être liée à plusieurs fiches, si un lien peut être retiré ou une fiche supprimée, l'ordre de la liste des clients, ce que sont les « conversations liées » d'une fiche, ni quel client proposer à la création d'un ticket quand les messages choisis viennent de plusieurs personnes. F18 ne dit pas si ces actions entrent à l'historique.

**Recommandation :**
1. Fiche client : nom obligatoire, 255 caractères au plus, sans unicité (deux homonymes possibles) ; e-mail facultatif, au format d'une adresse e-mail ; téléphone facultatif, texte libre de 50 caractères au plus ; notes facultatives, 4 096 caractères au plus. Erreurs sous le champ : « Saisissez le nom du client. », « Adresse e-mail invalide. », et une limite dépassée par « Ce champ ne doit pas dépasser {n} caractères. ».
2. Créer ou modifier une fiche, lier ou délier une identité demande la permission « Créer un client ou lier une identité Telegram » (R17 : administrateur, superviseur, agent relation client). Les autres voient les fiches en lecture seule (Q04). Aucune fiche n'est supprimée en V1, car des tickets peuvent y renvoyer.
3. Lier : depuis le panneau de contexte d'une conversation privée (« Lier à un client ») ou depuis la fiche participant, l'utilisateur choisit une fiche existante en cherchant une partie de son nom, sans tenir compte de la casse, ou crée une fiche à laquelle le participant est aussitôt lié. Délier : depuis la fiche client, « Délier » retire le lien ; la fiche et le participant restent.
4. Une identité peut être liée à plusieurs fiches (docs/04 le permet) ; un lien déjà existant entre la même fiche et la même identité est refusé avec « Cette identité est déjà liée à ce client. ». Le client proposé à la création d'un ticket est la fiche liée aux auteurs des messages entrants choisis, seulement si tous ces auteurs mènent à une seule et même fiche ; sinon aucun client n'est proposé.
5. Liste `/clients` : fiches triées par nom, 50 par page, avec un filtre « Nom » (partie du nom, sans tenir compte de la casse) ; chaque ligne montre le nom, l'e-mail, le téléphone et le nombre d'identités liées. Fiche client : nom, coordonnées, notes, identités liées (lien vers la fiche participant), conversations liées, c'est-à-dire celles où une identité liée a écrit un message entrant, et tickets dont elle est le client, les uns et les autres limités au périmètre de l'utilisateur (un intervenant n'y voit aucune conversation).
6. Fiche participant `/participants/{id}` : identifiant Telegram numérique, prénom et nom, `@nom d'utilisateur`, fiches clients liées, groupes connus (chats de groupe où il est membre, présent ou parti), conversations où il a écrit, limitées au périmètre.
7. La création et la modification d'une fiche, et chaque lien ajouté ou retiré, entrent à l'historique : `customer.created`, `customer.updated`, `customer.identity_linked`, `customer.identity_unlinked` (sujet : la fiche ; l'identité dans `details`) ; l'historique d'une fiche ne s'affiche pas en V1.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q50), dans docs/01 (F12), docs/03 §5, docs/04 (`customers`, `customer_identities`) et docs/06 §2, et suivie par la story 4.1. Elle reste à confirmer.

### Q51 — Création d'un ticket et messages liés : champs, sélection, ajout, pastilles

**Constat :** F09, R28, R31 et docs/03 §4.2 listent les champs du ticket et autorisent plusieurs messages par ticket et plusieurs tickets par message, sans fixer les champs obligatoires, leurs limites et leurs valeurs par défaut, la date d'échéance acceptée, l'effet d'un ticket créé « Résolu » ou « Fermé », les trous possibles dans les numéros, la façon d'enregistrer l'équipe et le responsable choisis (le service d'affectation est au Lot 5), les messages qu'on peut choisir (une note interne ?), leur nombre, ce qu'il advient d'un message déjà lié, si un lien se retire, ni quelles pastilles et quels tickets montrer à un utilisateur qui ne voit pas tous les tickets de la conversation.

**Recommandation :**
1. Champs : titre obligatoire, 200 caractères au plus ; description facultative, 10 000 caractères au plus ; statut parmi les cinq de R15, « Nouveau » par défaut ; priorité « Normale » par défaut ; échéance facultative, une date sans heure, toute date valide acceptée (une date passée rend le ticket en retard aussitôt) ; équipe obligatoire, choisie parmi toutes les équipes (Q25) ; responsable facultatif, membre actif de l'équipe choisie (R16) ; client facultatif. Les tags viennent avec le Lot 5 (F13). Erreurs sous le champ : « Saisissez un titre. », « Choisissez une équipe. », « Cet agent n'appartient pas à l'équipe choisie. ». Après la création : « Ticket SAV-000124 créé. » (EXPERIENCE.md).
2. Un ticket créé « Résolu » ou « Fermé » reçoit sa date de résolution ou de fermeture à la création.
3. Le numéro est pris dans une séquence PostgreSQL, dans la transaction de création. Un numéro pris par une création annulée n'est jamais réutilisé : la suite peut avoir des trous.
4. L'équipe et le responsable choisis à la création sont enregistrés par le service d'affectation (`app/Domain/Assignments`, INV-7), qui écrit `ticket_assignments` (auteur : le créateur) et l'historique `ticket.assigned` ; la création écrit `ticket.created`. Ce service naît au Lot 4 pour cette première affectation ; la réaffectation reste au Lot 5 (F11).
5. Depuis une conversation, le ticket part d'au moins un message choisi : la barre du mode sélection (« Créer un ticket ») ou l'action rapide « Créer un ticket à partir de ce message ». Sans message, l'utilisateur passe par « Nouveau ticket » de la liste des tickets. L'équipe est proposée d'après la conversation, le client d'après Q50 §4. Il faut voir la conversation et avoir la permission de créer un ticket (R17 : « depuis une conversation : périmètre »).
6. Messages qu'on peut choisir : messages entrants et réponses, quel que soit leur statut d'envoi ; jamais une note interne, que l'intervenant ne doit pas voir (R17). Une action porte de 1 à 50 messages, tous de la conversation du ticket (R31) ; sinon elle est refusée sans rien enregistrer.
7. « Ajouter à un ticket existant » propose les tickets de la même conversation que l'utilisateur voit, quel que soit leur statut, les plus récents d'abord ; il faut la permission « Ajouter des messages à un ticket existant ». Un message déjà lié au ticket est ignoré ; si tous le sont : « Ces messages sont déjà liés à ce ticket. ». L'ajout ne change ni le statut, ni l'échéance, ni l'affectation du ticket ; il entre à l'historique (`ticket.messages_added`, identifiants des messages ajoutés dans `details`). Après l'ajout : « {n} messages ajoutés à SAV-000124. ».
8. Un lien entre un message et un ticket ne se retire pas en V1.
9. Pastilles : sous chaque message lié, une pastille (numéro et statut) par ticket que l'utilisateur voit, triées par numéro ; un ticket hors de son périmètre n'apparaît ni en pastille ni dans « Tickets de cette conversation » du panneau de contexte, qui liste les tickets visibles de la conversation, les plus récents d'abord. Le mode sélection et les actions de ticket sont absents pour qui ne peut pas créer de ticket ni ajouter de messages (observateur).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q51), dans docs/01 (F09), docs/02 (R28, R31), docs/03 §3.2 et §4.2, docs/04 (`tickets`, `ticket_messages`) et docs/06 §2, et suivie par les stories 4.2 et 4.3. Elle reste à confirmer.

### Q52 — Modification, statut, échéance, commentaires et historique d'un ticket

**Constat :** R15, R17, R32 et F18 fixent les statuts, les droits et l'existence des commentaires et de l'historique, sans dire quelles transitions de statut sont permises, ce que deviennent les dates de résolution et de fermeture, si le client d'un ticket se modifie, comment s'affiche l'échéance, la longueur d'un commentaire, s'il se modifie ou se supprime, ni les noms d'action et les phrases de l'historique affiché dans le ticket (F10).

**Recommandation :**
1. Modifier titre, description, priorité, échéance (qu'on peut vider) et client demande la permission « Modifier un ticket » et le périmètre ; mêmes limites qu'à la création (Q51 §1). L'équipe et le responsable changent par l'affectation (Lot 5, F11).
2. Statut : toute transition entre les cinq statuts est permise, sans enchaînement imposé (docs/01 §5 : pas d'automatisation). Passer à « Résolu » renseigne la date de résolution ; passer à « Fermé » la date de fermeture, en gardant la date de résolution ; revenir à « Nouveau », « Ouvert » ou « En attente » efface les deux. Une valeur déjà en place ne change rien et n'entre pas à l'historique ; deux demandes simultanées passent l'une après l'autre, la dernière l'emporte (comme Q46).
3. Échéance : affichée en date complète (« 12 déc. 2026 ») ; la mention « En retard » suit Q23, Q29 et AD-15 et disparaît dès que le ticket passe « Résolu » ou « Fermé ».
4. Commentaire : texte seul, de 1 à 4 096 caractères, sans fichier ; visible par tous ceux qui voient le ticket ; ajouté par qui a la permission « Commenter un ticket » et voit le ticket, demandeur et intervenant compris. Il ne se modifie ni ne se supprime en V1 et ne change ni le statut, ni l'échéance, ni l'affectation. Les commentaires s'affichent du plus ancien au plus récent, avec auteur et date. Erreurs sous le champ : « Saisissez un commentaire. », « Le commentaire ne doit pas dépasser 4 096 caractères. ». Les mentions `@collègue` viennent avec le Lot 5 (F14).
5. Historique : noms d'action `ticket.created`, `ticket.assigned`, `ticket.updated` (champs modifiés, avec ancienne et nouvelle valeur pour la priorité, l'échéance et le client, jamais le texte du titre ni de la description), `ticket.status_changed` (`{"from": …, "to": …}`), `ticket.messages_added`, `ticket.comment_added` (identifiant du commentaire, jamais son texte).
6. Le détail du ticket affiche son historique du plus récent au plus ancien : auteur, phrase en français, date au format court avec la date complète au survol. Phrases : « a créé le ticket », « a affecté le ticket à {équipe} » ou « … à {équipe} · {agent} », « a modifié {champs} », « a changé la priorité de {ancienne} à {nouvelle} », « a changé l'échéance », « a changé le statut de {ancien} à {nouveau} », « a ajouté {n} messages », « a ajouté un commentaire ».

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q52), dans docs/01 (F09, F10), docs/02 (R15, R32), docs/03 §4.3, docs/04 (`tickets`, `ticket_comments`, `activity_logs`) et docs/06 §2, et suivie par les stories 4.4 et 4.5. Elle reste à confirmer.

### Q53 — Listes de tickets, vue de l'intervenant et temps réel des tickets

**Constat :** F10 et docs/03 §4.1 nomment les vues et les filtres de la liste des tickets, sans définir « Mon équipe » et « Non affectés », la vue par défaut, le tri, la pagination ni le compteur de l'entrée « Tickets » de la navigation (EXPERIENCE.md). Q21 donne à l'intervenant les seuls messages liés, sans dire ce qu'il voit d'un message lié qui cite un message non lié, ni si la même règle vaut pour un superviseur d'une autre équipe qui voit le ticket sans voir la conversation. Enfin, Q49 annonce le canal `team.{id}.tickets` avec le Lot 4, alors que docs/05 §6 réserve le temps réel aux messages, aux affectations et aux notifications, qui sont au Lot 5.

**Recommandation :**
1. Vues : « Mes tickets » (responsable : l'utilisateur), « Mes demandes » (créés par l'utilisateur), « Mon équipe » (équipe du ticket parmi les équipes de l'utilisateur), « Non affectés » (équipe parmi celles de l'utilisateur, sans responsable ; toutes les équipes pour l'accès global) et « Tous », réservée à l'accès global. Chaque vue reste limitée au périmètre (AD-2). Vue par défaut : « Mes tickets ».
2. Filtres combinables avec la vue, conservés dans l'URL : statut (plusieurs valeurs), priorité, équipe (toutes les équipes), agent (membres de l'équipe choisie, sinon de toutes les équipes proposées), « En retard ». Une valeur invalide est ignorée ; « Effacer les filtres » quand un filtre est actif (comme Q44).
3. Tri par date de création, la plus récente en tête ; 50 lignes par page ; une page au-delà de la dernière renvoie à la dernière. Ligne : numéro, titre, client, statut, priorité, équipe et responsable (« Non affecté » sans responsable), échéance avec « En retard », date de création et demandeur.
4. États vides : « Aucun ticket pour l'instant. » ; avec des filtres, « Aucun ticket ne correspond à ces filtres. » et « Effacer les filtres ». L'entrée « Tickets » de la navigation affiche le nombre de mes tickets ouverts (responsable : l'utilisateur ; statut nouveau, ouvert ou en attente, F17).
5. Messages liés : tout utilisateur qui voit un ticket lit ses messages liés, même sans voir la conversation (AD-2 : `Message::visibleTo` ajoute les messages liés à un ticket visible ; la pièce jointe suit son message). Ils s'affichent en lecture seule, du plus ancien au plus récent, avec auteur, date et pièces jointes. Le lien « Voir dans la conversation » n'apparaît qu'à qui voit la conversation. Le rappel d'un message cité n'apparaît que si ce message est lui aussi visible ; sinon il est omis. L'URL d'une conversation reste refusée à l'intervenant (403, Q21) et renvoie 404 à qui ne la voit pas.
6. Temps réel : le Lot 4 publie ses événements de domaine après validation (AD-4), sans les diffuser. La diffusion des événements de ticket sur `team.{id}.tickets` et `user.{id}` arrive au Lot 5, avec les affectations et les notifications ; cette recommandation remplace la mention du Lot 4 au point 1 de Q49. En attendant, les écrans de ticket, les pastilles et « Tickets de cette conversation » se mettent à jour au rechargement.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q53), dans docs/01 (F10), docs/02 (R17), docs/03 §4.1 et §4.3, docs/05 §6 et docs/06 §1 et §2, et suivie par les stories 4.6 et 4.7. Elle reste à confirmer.

## Questions issues de la story 4.1

Relevées le 19 décembre 2026 pendant le plan de la story « Les fiches clients relient une ou plusieurs identités Telegram et sont visibles par tous » (`_bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/`). En attendant la décision, la story suit la recommandation.

### Q54 — Fiches clients : textes, dialogue « Lier à un client », conversations liées, groupes connus, historique

**Constat :** Q50 fixe les champs, la liaison, la liste et le contenu des fiches, sans fixer les messages de confirmation, l'état vide d'une liste filtrée, l'ordre à nom égal, ce que propose le dialogue « Lier à un client » avant toute saisie et combien de fiches il montre, le nom proposé pour une fiche créée depuis ce dialogue, l'ordre et le nombre des conversations listées sur une fiche, l'ordre des groupes connus et la marque d'un groupe quitté, ce que porte l'historique d'une modification (Q50 §7 ne fixe que le sujet et l'identité), ni le sort d'une modification sans changement, de deux liaisons identiques simultanées ou d'un lien déjà retiré.

**Recommandation :**
1. Textes : après une création « Client créé. », après une modification « Client enregistré. », après une liaison « Identité liée. », après « Délier » « Identité déliée. ». « Délier » agit sans confirmation (le lien se recrée). Liste vide : « Aucun client enregistré. » ; filtre sans résultat : « Aucun client ne correspond à ce nom. » avec « Effacer le filtre ».
2. Liste : tri par nom sans tenir compte de la casse, puis par ordre de création ; filtre conservé dans l'URL (`?nom=`) ; une page au-delà de la dernière renvoie à la dernière (comme Q53 §3). E-mail de 255 caractères au plus ; espaces de début et de fin retirés ; un champ facultatif laissé vide est enregistré vide.
3. Dialogue « Lier à un client » : un champ « Rechercher un client » et au plus 20 fiches triées par nom, les 20 premières avant toute saisie ; « Lier » enregistre le lien ; « Créer un client » ouvre le formulaire de fiche, nom pré-rempli avec le texte cherché, sinon avec le nom affiché du participant. Un refus (lien en double) s'affiche dans le dialogue.
4. Fiche client et fiche participant : conversations liées triées par dernier message, les plus récentes d'abord, 50 au plus, chacune avec son nom affiché, son type (Privé, Groupe), son équipe et son statut, et un lien vers la conversation. Sans conversation : « Aucune conversation dans votre périmètre. » ; sans la permission de voir les conversations : « Votre rôle n'a pas accès aux conversations. » (maquette).
5. Fiche participant : groupes connus = chats de groupe (groupe ou supergroupe) où il a une ligne de membre, triés par titre (à défaut « Groupe » et l'identifiant Telegram, Q43) ; un groupe quitté ou dont il a été exclu porte la mention « Parti ». Fiches clients liées triées par nom ; sans fiche : « Non lié ».
6. Panneau de contexte : le participant d'une conversation privée et chaque membre d'un groupe mènent à leur fiche participant ; une fois une fiche liée, « Lier à un client » quitte le panneau (une autre fiche se lie depuis la fiche participant) ; sans fiche ni permission de lier : « Aucun client lié. ».
7. Historique : `customer.created` sans détail ; `customer.updated` porte les noms des champs modifiés (`{"fields": ["phone"]}`), jamais leurs valeurs ; une modification sans changement n'écrit rien ; `customer.identity_linked` et `customer.identity_unlinked` portent `{"participant_id": …}`. « Créer un client » depuis le dialogue écrit `customer.created` puis `customer.identity_linked` dans la même transaction.
8. Deux liaisons simultanées de la même identité à la même fiche n'enregistrent qu'un lien ; l'autre reçoit « Cette identité est déjà liée à ce client. ». Délier un lien déjà retiré, ou viser une fiche ou un participant absent : « introuvable » (404).
9. Un index sur `messages (sender_participant_id, conversation_id)` sert les conversations liées d'une fiche.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q54), dans docs/01 (F12), docs/03 §3.2 et §5, docs/04 (`customer_identities`, `activity_logs`) et docs/06 §2, et suivie par la story 4.1. Elle reste à confirmer.

## Questions issues de la story 4.2

Relevées le 19 décembre 2026 pendant le plan de la story « Un utilisateur crée un ticket numéroté sans conversation, pour n'importe quelle équipe, et le retrouve » (`_bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/`). En attendant la décision, la story suit la recommandation.

### Q55 — Ticket sans conversation : textes, dialogue, numéro, historique, détail et listes

**Constat :** Q51 fixe les champs obligatoires, les limites et trois messages d'erreur, sans dire le message d'un titre ou d'une description trop longs, d'un statut, d'une priorité, d'une échéance ou d'un client refusés, comment choisir le client dans le dialogue, quelle équipe est présélectionnée, quels membres sont proposés comme responsable, quelle date reçoit un ticket créé « Fermé », ce que devient la suite des numéros quand le préfixe change ou dépasse 999 999, ce que portent `ticket.created` et `ticket.assigned`, ni ce qu'affichent le détail et la liste des tickets avant leurs vues (Q53), ni l'ordre et la limite des tickets d'une fiche client (Q50 §5).

**Recommandation :**
1. Erreurs sous le champ, en plus de Q51 §1 : « Le titre ne doit pas dépasser 200 caractères. », « La description ne doit pas dépasser 10 000 caractères. », « Choisissez un statut de la liste. », « Choisissez une priorité de la liste. », « Saisissez une date valide. » (date `AAAA-MM-JJ` qui existe au calendrier), « Choisissez un client de la liste. » (fiche inconnue) ; une équipe inconnue donne « Choisissez une équipe. », un responsable inconnu, désactivé ou hors de l'équipe « Cet agent n'appartient pas à l'équipe choisie. ». Espaces de début et de fin retirés ; une description vide est enregistrée vide. Une création refusée n'enregistre rien et ne consomme pas de numéro.
2. Dialogue « Nouveau ticket » : « Client » est un champ de recherche comme « Lier à un client » (Q54 §3 : 20 fiches au plus, triées par nom), « Aucun » par défaut ; « Statut » propose les cinq statuts ; « Équipe » propose toutes les équipes triées par nom, la première équipe de l'utilisateur (par nom) présélectionnée, aucune s'il n'en a pas ; « Agent » propose « Personne en particulier » (par défaut) puis les membres actifs de l'équipe choisie, triés par nom, quel que soit leur rôle ; changer d'équipe remet « Personne en particulier ».
3. Un ticket créé « Résolu » reçoit sa date de résolution ; créé « Fermé », sa seule date de fermeture (la date de résolution reste vide).
4. Numéro : le préfixe `TICKET_NUMBER_PREFIX` (vide : `SAV`) est lu à la création ; changer le préfixe ne renumérote aucun ticket et la suite continue (`SAV-000002` puis `TST-000003`), une seule séquence servant tous les préfixes ; au-delà de 999 999 le nombre garde tous ses chiffres (`SAV-1000000`).
5. Historique : `ticket.created` sans détail, puis `ticket.assigned` avec `{"team_id": …, "user_id": …}` (`user_id` vide sans responsable) ; sujet : le ticket. La ligne `ticket_assignments` est écrite même sans responsable.
6. Détail `/tickets/{id}` : numéro, titre, description (« Aucune description. » si vide), statut, priorité, échéance en date complète (« 12 déc. 2026 », « — » si vide), équipe, responsable (« Non affecté » si vide), client avec lien vers sa fiche (« — » si vide), demandeur, date de création au format court avec la date complète au survol, et « Ticket sans conversation ». La mention « En retard » vient avec la story 4.4.
7. Liste `/tickets` avant ses vues (story 4.6) : tous les tickets du périmètre, du plus récent au plus ancien (date de création, puis identifiant), 50 par page, une page au-delà de la dernière renvoie à la dernière ; liste vide : « Aucun ticket pour l'instant. » ; sans responsable : « Non affecté ».
8. Fiche client, « Tickets liés » : tickets du périmètre dont elle est le client, les plus récents d'abord, 50 au plus, chacun avec numéro, titre, statut, priorité, équipe et responsable ; sans ticket : « Aucun ticket dans votre périmètre. » (maquette).
9. L'événement `TicketCreated` porte le seul identifiant du ticket ; il n'a aucun écouteur au Lot 4 (Q53 §6).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q55), dans docs/01 (F09), docs/02 (R28), docs/03 §4.1, §4.2, §4.3 et §5.1, docs/04 (`tickets`, `ticket_assignments`, `activity_logs`) et docs/06 §2, et suivie par la story 4.2. Elle reste à confirmer.

## Questions issues de la story 4.3

Relevées le 19 décembre 2026 pendant le plan de la story « L'agent crée un ticket depuis des messages choisis, y ajoute une relance et lie un message à deux tickets » (`_bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/`). En attendant la décision, la story suit la recommandation.

### Q56 — Tickets depuis des messages : refus, mode sélection, dialogues, pastilles, panneau de contexte, messages liés, historique

**Constat :** Q51 fixe les messages qu'on peut choisir, leur nombre, l'ajout à un ticket existant et les pastilles, sans dire la réponse à un ajout vers un ticket d'une autre conversation, les textes d'un refus (aucun message, plus de 50, note interne, message d'une autre conversation), ce qu'affiche la barre de sélection avant la première case cochée ou au singulier, ce que font `S`, `T` et l'action rapide, ce que contient le dialogue de création ouvert depuis la sélection (aperçu, titre, équipe quand la conversation n'en a pas), comment se lit « une seule et même fiche » quand un auteur est lié à plusieurs fiches (Q50 §4), les textes du dialogue « Ajouter à un ticket existant », le nombre de tickets listés dans le panneau de contexte, l'ordre des pastilles quand le préfixe change, ce qu'affiche le détail du ticket pour ses messages liés avant la story 4.7, ni ce que porte l'historique d'une création depuis des messages.

**Recommandation :**
1. Refus : un ticket d'une autre conversation, sans conversation ou hors du périmètre est « introuvable » (404), comme un ticket inconnu. Une action sans message : « Choisissez au moins un message. » ; plus de 50 : « Choisissez 50 messages au plus. » ; une note interne, un message d'une autre conversation, inconnu ou en double : « Ces messages ne peuvent pas être liés à un ticket. ». Une création refusée n'enregistre rien et ne consomme pas de numéro (Q55 §1).
2. Mode sélection : « Sélectionner des messages » l'ouvre ou le ferme ; `S` l'ouvre (sans effet s'il est ouvert) ; `T` ouvre la création quand au moins un message est coché ; « Annuler » et `Échap` le ferment et décochent tout. La barre s'affiche dès l'ouverture : « Aucun message sélectionné » (boutons inactifs), « 1 message sélectionné », « {n} messages sélectionnés ». À 50 messages cochés, les autres cases sont inactives. « Créer un ticket » demande la permission de créer, « Ajouter à un ticket existant » celle d'ajouter des messages ; ce dernier est inactif sans ticket visible dans la conversation. Changer de conversation ferme le mode ; charger les messages précédents ou une mise à jour en direct garde la sélection.
3. Action rapide : au survol ou au focus d'un message entrant ou d'une réponse, « Créer un ticket à partir de ce message » ouvre le dialogue avec ce seul message ; elle est absente pendant le mode sélection et pour qui ne peut pas créer de ticket.
4. Dialogue de création depuis des messages : celui de « Nouveau ticket » (Q55 §2), titre « Nouveau ticket », avec en tête « Messages liés ({n}) » (auteur, date, début du texte, sinon le type), dans l'ordre du fil. Titre et description partent vides. L'équipe présélectionnée est celle de la conversation, sinon celle de Q55 §2. Le client proposé (Q50 §4) est la fiche commune quand chaque message entrant choisi a un auteur lié à exactement une fiche et que c'est la même pour tous ; une réponse ne compte pas ; sans message entrant, un auteur sans fiche ou lié à plusieurs fiches, aucun client. Après la création, l'utilisateur reste dans la conversation : « Ticket {numéro} créé. », et le mode sélection se ferme.
5. Dialogue « Ajouter à un ticket existant » : « 1 message à ajouter. » ou « {n} messages à ajouter. », puis « Seuls les tickets de cette conversation sont proposés. » ; un choix par ticket (numéro, statut, titre), le plus récent présélectionné ; boutons « Annuler » et « Ajouter ». Le message de confirmation compte les messages réellement ajoutés : « 1 message ajouté à {numéro}. », « {n} messages ajoutés à {numéro}. ». Deux ajouts simultanés du même message ne le lient qu'une fois ; celui qui n'ajoute plus rien reçoit « Ces messages sont déjà liés à ce ticket. ».
6. Pastille : « {numéro} · {statut} » en police à chasse fixe, lien vers le ticket ; triées par la partie numérique du numéro (un préfixe changé ne casse pas l'ordre). L'observateur voit les pastilles des tickets de son périmètre, sans sélection.
7. Panneau de contexte : « Tickets de cette conversation ({n}) », `n` étant le nombre de tickets visibles de la conversation ; les 50 plus récents sont listés (numéro, statut, titre, lien vers le ticket) ; sans ticket : « Aucun ticket. ». Le dialogue d'ajout propose ces mêmes tickets.
8. Détail du ticket : « Messages liés ({n}) » avec les messages liés que l'utilisateur voit, du plus ancien au plus récent (auteur, date, texte sinon le type, pièces jointes), sans rappel du message cité ; sans message visible : « Aucun message lié. ». « Voir dans la conversation » n'apparaît qu'à qui voit la conversation (permission et périmètre). L'élargissement aux messages liés pour qui ne voit pas la conversation vient avec la story 4.7 (Q53 §5).
9. Historique : une création depuis des messages écrit `ticket.created` avec `{"message_ids": […]}`, puis `ticket.assigned` (Q55 §5) ; un ajout écrit `ticket.messages_added` avec les seuls identifiants ajoutés, rien quand tout était déjà lié. L'événement `TicketMessagesAdded` porte l'identifiant du ticket et ceux des messages ajoutés ; aucun écouteur ni diffusion au Lot 4 (Q53 §6).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q56), dans docs/01 (F09), docs/02 (R31), docs/03 §3.2, §4.2 et §4.3, docs/04 (`ticket_messages`, `activity_logs`) et docs/06 §2, et suivie par la story 4.3. Elle reste à confirmer.

## Questions issues de la story 4.4

Relevées le 19 décembre 2026 pendant le plan de la story « Statut, priorité, échéance et « en retard » se modifient et s'inscrivent à l'historique du ticket » (`_bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/`). En attendant la décision, la story suit la recommandation.

### Q57 — Modification et statut d'un ticket : dialogue « Modifier », menu « Statut », dates, « En retard », historique affiché

**Constat :** Q52 fixe les droits, les transitions, l'effet de « Résolu », « Fermé » et d'un retour en cours sur les dates, les noms d'action et les phrases de l'historique, sans dire où se trouvent « Modifier » et le menu « Statut », les messages de confirmation, ce que fait une modification sans changement, la date de fermeture quand un ticket « Fermé » repasse « Résolu », où s'affiche « En retard » et quand il se met à jour, ce que porte exactement `ticket.updated`, quelle phrase afficher quand une seule modification change plusieurs champs, le singulier de « a ajouté {n} messages », les noms affichés pour `ticket.assigned`, ni le nombre de lignes et l'état vide de la section « Historique ».

**Recommandation :**
1. « Modifier » : bouton de l'en-tête du détail, présent seulement avec la permission « Modifier un ticket » et le périmètre ; il ouvre le dialogue « Modifier le ticket » : Titre, Description, Priorité, Échéance (champ date, qu'on peut vider), Client (même recherche que « Nouveau ticket », Q55 §2, avec « Aucun ») ; boutons « Annuler » et « Enregistrer » ; sous le titre du dialogue : « Le statut, l'équipe et le responsable ne se changent pas ici. ». Le formulaire entier est renvoyé : un champ vidé est enregistré vide. Mêmes limites et mêmes erreurs qu'à la création (Q51 §1, Q55 §1). Après l'enregistrement : « Ticket enregistré. » ; sans aucun changement, rien n'est écrit et le dialogue se ferme sans message.
2. Statut : dans « Détails », un menu « Statut » remplace la pastille pour qui peut changer le statut (permission et périmètre) ; le choix s'enregistre aussitôt, puis « Statut mis à jour. ». Une valeur hors de la liste : « Choisissez un statut de la liste. ». Deux modifications ou changements de statut simultanés passent l'un après l'autre sous un verrou de ligne : le dernier l'emporte (comme Q52 §2).
3. Dates : passer à « Résolu » renseigne une nouvelle date de résolution et efface la date de fermeture (cas d'un ticket « Fermé » qui repasse « Résolu ») ; passer à « Fermé » renseigne la date de fermeture et garde la date de résolution telle quelle, vide si le ticket n'a jamais été résolu (comme Q55 §3).
4. « En retard » : affiché en rouge à côté de l'échéance, dans « Détails », calculé par le serveur au chargement de la page (Q29, AD-15) ; une page restée ouverte au passage de minuit ne change qu'au rechargement (Q53 §6).
5. `ticket.updated` : une seule ligne par enregistrement, `{"fields": [...]}` avec les noms des colonnes modifiées dans l'ordre `title`, `description`, `priority`, `due_at`, `customer_id`, et pour la priorité, l'échéance et le client `{"from": …, "to": …}` (valeur de l'enum, date `AAAA-MM-JJ` ou vide, identifiant de fiche ou vide), jamais le texte du titre ni de la description. `ticket.status_changed` porte `{"from": …, "to": …}` (valeurs de l'enum).
6. Phrases : seule la priorité modifiée, « a changé la priorité de {ancienne} à {nouvelle} » ; seule l'échéance, « a changé l'échéance » ; sinon « a modifié » suivi des champs (« le titre », « la description », « la priorité », « l'échéance », « le client »), reliés par des virgules et « et » (« a modifié le titre et la priorité »). « a ajouté 1 message » au singulier. `ticket.assigned` affiche les noms actuels de l'équipe et de l'agent (« a affecté le ticket à Support · Hery R. »). Une création depuis des messages affiche « a créé le ticket ».
7. Section « Historique » : sous les messages liés, les 200 dernières lignes dont le ticket est le sujet, de la plus récente à la plus ancienne (ordre d'enregistrement) ; chaque ligne : auteur en gras, phrase, date courte avec la date complète au survol ; sans ligne : « Aucune action enregistrée. ».
8. Les événements `TicketUpdated` (identifiant du ticket, noms des champs) et `TicketStatusChanged` (identifiant, ancien et nouveau statut) sont publiés après validation ; aucun écouteur ni diffusion au Lot 4 (Q53 §6).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q57), dans docs/01 (F09, F18), docs/02 (R15), docs/03 §4.3, docs/04 (`tickets`, `activity_logs`) et docs/06 §2, et suivie par la story 4.4. Elle reste à confirmer.

## Questions issues de la story 4.5

Relevées le 19 décembre 2026 pendant le plan de la story « Les commentaires internes du ticket sont partagés avec l'équipe et ne partent jamais vers Telegram » (`_bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/`). En attendant la décision, la story suit la recommandation.

### Q58 — Commentaires de ticket : section, composeur, textes, ticket fermé, historique

**Constat :** Q24, R32 et Q52 §4 fixent l'existence du fil, ses droits, sa longueur, l'absence de fichier, de modification et de suppression, l'ordre d'affichage et deux messages d'erreur, sans dire où se place le fil dans le détail du ticket, son titre et son état vide, les textes du composeur, s'il y a un message après l'ajout, le texte du refus d'un fichier, comment s'affiche le texte saisi (retours à la ligne, balises), combien de commentaires s'affichent, si un ticket « Résolu » ou « Fermé » se commente encore, si un commentaire change la date de modification du ticket, ni quel est le sujet de la ligne `ticket.comment_added`.

**Recommandation :**
1. Section « Commentaires internes », avec la mention « Jamais envoyés au client. », placée entre « Messages liés » (ou « Conversation » pour un ticket sans conversation) et « Historique » (maquette). Elle montre tous les commentaires du ticket, du plus ancien au plus récent (ordre d'enregistrement), sans pagination en V1 ; chacun sur le fond jaune des notes : auteur en gras, date courte avec la date complète au survol, texte. Sans commentaire : « Aucun commentaire. ».
2. Texte : espaces de début et de fin retirés à l'enregistrement, longueur comptée en caractères ; affiché en texte brut, retours à la ligne gardés, aucune balise interprétée.
3. Composeur, sous le fil, seulement pour qui peut commenter (permission « Commenter un ticket » et périmètre) : champ jaune intitulé « Ajouter un commentaire », texte d'invite « Commentaire visible uniquement par l'équipe. Il ne sera jamais envoyé sur Telegram. », aide « Ctrl + Entrée pour ajouter », bouton « Ajouter le commentaire » ; pas de « Joindre ». Après l'ajout, le champ se vide et le commentaire apparaît en bas du fil, sans message de confirmation (comme une note, Q46). Un refus garde le texte saisi. La mention `@collègue` et son aide viennent avec le Lot 5 (F14).
4. Seul le texte est lu dans la requête : le ticket vient de l'adresse, l'auteur de la session, la date du serveur. Une requête qui porte un fichier, quel que soit le champ, est refusée avec « Un commentaire ne peut pas porter de fichier. », sans rien enregistrer (comme Q48 §7). Sans la permission : 403 avant tout ; ticket inconnu ou hors du périmètre : 404 ; puis la saisie.
5. Un ticket se commente quel que soit son statut, « Résolu » et « Fermé » compris. Le commentaire ne rouvre pas le ticket et ne change ni sa date de modification (`updated_at`), ni ses dates de résolution et de fermeture. Deux commentaires simultanés sont tous deux enregistrés, sans verrou.
6. Historique : `ticket.comment_added` a le ticket pour sujet (la ligne apparaît dans son historique, « a ajouté un commentaire ») et `{"comment_id": …}` pour seul détail, écrite dans la transaction du commentaire. L'événement `TicketCommentAdded` (identifiants du ticket et du commentaire) est publié après validation, sans écouteur ni diffusion au Lot 4 (Q53 §6) : les collègues voient le commentaire au rechargement. Ni l'historique, ni l'événement, ni les journaux ne portent le texte.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q58), dans docs/01 (F09), docs/02 (R32), docs/03 §4.3, docs/04 (`ticket_comments`, `activity_logs`) et docs/06 §2, et suivie par la story 4.5. Elle reste à confirmer.

## Questions issues de la story 4.6

Relevées le 19 décembre 2026 pendant le plan de la story « La liste des tickets offre les vues Mes tickets, Mes demandes, Mon équipe, Non affectés et le filtre En retard » (`_bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/`). En attendant la décision, la story suit la recommandation.

### Q59 — Liste des tickets : paramètres d'URL, statuts des vues, menus, états vides, compteur

**Constat :** Q53 fixe les vues, les filtres, le tri, la pagination, les états vides et le compteur de navigation, sans dire comment la vue et les filtres s'écrivent dans l'URL, si une vue cache les tickets résolus ou fermés (la maquette masque les tickets fermés hors « Tous », Q53 ne le prévoit pas), si « Mes demandes » est proposée à qui ne peut pas créer de ticket (la maquette la masque), ce qui rend « inconnue » une valeur d'équipe ou d'agent, si le menu « Agent » propose les comptes désactivés, ce que devient l'agent choisi quand l'équipe change, ce que vide « Effacer les filtres » (la vue est-elle un filtre ?), le texte d'une vue vide sans filtre (la maquette dit « Aucun ticket dans cette vue. », Q53 « Aucun ticket pour l'instant. »), ni la forme du client, de la date de création et de « En retard » dans la ligne.

**Recommandation :**
1. URL : `vue` (`mes-tickets`, `mes-demandes`, `mon-equipe`, `non-affectes`, `tous`), `statut` (valeurs de l'énumération séparées par des virgules : `statut=new,open`), `priorite`, `equipe`, `agent_id` (comme la boîte de conversations, Q44), `en_retard=1` et `page`. La vue par défaut ne s'écrit pas : `/tickets` affiche « Mes tickets ». Changer de vue ou de filtre revient à la première page ; les liens de pagination et la redirection d'une page au-delà de la dernière gardent la vue et les filtres.
2. Vues : proposées à tout utilisateur qui voit les tickets, « Mes demandes » comprise (un ancien créateur peut avoir des demandes) ; « Tous » seulement avec l'accès global aux tickets (permission, jamais un nom de rôle). Aucune vue ne limite les statuts : les tickets résolus et fermés y restent, le filtre « Statut » les écarte au besoin. « Non affectés » retient les tickets sans responsable de ses équipes (toutes avec l'accès global), quel que soit leur statut. Une vue inconnue, ou « Tous » demandée sans l'accès global, affiche la vue par défaut, sans redirection ni erreur.
3. Filtres : « Statut » accepte plusieurs valeurs (un ticket en a l'une), « Priorité » une valeur, « Équipe » une équipe parmi toutes, triées par nom, « Agent » un responsable parmi les membres de l'équipe choisie, sinon de toutes les équipes, triés par nom, comptes désactivés compris (comme Q44 §5). Est ignorée sans erreur : une vue, un statut ou une priorité hors de la liste (les autres statuts demandés restent), une équipe inexistante, un agent absent du menu « Agent » (par exemple hors de l'équipe choisie), `en_retard` autre que `1`. Changer d'équipe remet « Agent » à « Tous les agents ». « Effacer les filtres » vide les filtres et garde la vue : la vue n'est pas un filtre. Chaque résultat reste limité au périmètre (AD-2).
4. États vides : sans filtre actif, « Aucun ticket pour l'instant. », quelle que soit la vue ; avec au moins un filtre, « Aucun ticket ne correspond à ces filtres. » et « Effacer les filtres ».
5. Ligne : client = nom de la fiche, sinon « — » ; responsable, sinon « Non affecté » ; échéance en date complète avec « En retard » en rouge à côté, calculé par le serveur au chargement par `Ticket::overdue()` (Q57 §4) ; date de création au format court avec la date complète au survol (Q30) ; demandeur = nom de son créateur.
6. Compteur : l'entrée « Tickets » affiche le nombre de tickets visibles dont l'utilisateur est le responsable, aux statuts nouveau, ouvert ou en attente, zéro compris ; il est nul sans la permission de voir les tickets. Il est recalculé à chaque chargement de page, sans mise à jour en direct avant le Lot 5 (Q53 §6).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q59), dans docs/01 (F10), docs/02 (R17), docs/03 §4.1 et docs/06 §2, et suivie par la story 4.6. Elle reste à confirmer.

## Questions issues de la story 4.7

Relevées le 24 décembre 2026 pendant le plan de la story « L'intervenant suit ses tickets et lit seulement leurs messages liés, jamais la conversation » (`_bmad-output/initiative-sav-v1/tickets/epic-tickets-et-clients/`). En attendant la décision, la story suit la recommandation, la plus restrictive à chaque point.

### Q60 — Messages liés lus sans voir la conversation : contenu montré, fichiers, durée de l'accès, temps réel

**Constat :** Q21 et Q53 §5 ouvrent les messages liés et leurs fichiers à tout utilisateur qui voit le ticket, sans dire quelles informations accompagnent un message lié (groupe d'origine, fiche de l'auteur, autres tickets du message, motif d'échec d'une réponse), si l'utilisateur est averti qu'il ne voit qu'une partie des échanges (la maquette l'affiche, aucun document ne le prévoit), si un message cité lié à un autre ticket visible compte comme visible, ce que devient une photo d'un même envoi groupé quand elle n'est pas liée, si l'accès dure après la réaffectation ou la fermeture du ticket, ni si un compte encore affecté à une conversation qu'il ne peut plus voir (rôle devenu intervenant) continue de recevoir les signaux de cette conversation sur son canal personnel. Q56 §8 affiche les messages liés sans aucun rappel de message cité, alors que Q53 §5 le prévoit quand ce message est visible.

**Recommandation :**
1. Contenu : un message lié montre son auteur, sa date, son texte actuel (sinon son type), ses fichiers et, s'il y a lieu, le rappel du message cité ; rien d'autre n'est envoyé au navigateur : ni identifiant ou nom de la conversation, ni fiches de l'auteur, ni autres tickets du message, ni état ou motif d'échec d'un envoi. La règle est la même pour tous ceux qui voient le ticket ; seul le lien « Voir dans la conversation » dépend du droit de voir la conversation.
2. Mention, sous les messages liés, pour qui voit le ticket sans voir sa conversation : « Vous voyez uniquement les messages liés à ce ticket, pas le reste de la conversation. ».
3. Rappel d'un message cité : affiché seulement si l'utilisateur voit le message cité, par la conversation ou par un ticket visible ; sinon omis, sans indiquer qu'un message est cité. Ce point remplace « sans rappel du message cité » de Q56 §8.
4. Fichiers : seuls ceux des messages liés. Dans un envoi groupé de plusieurs photos, chaque photo est un message : une photo non liée reste introuvable (404).
5. Durée : l'accès est recalculé à chaque requête. Un ticket qui sort du périmètre retire aussitôt ses messages et leurs fichiers (404) ; un ticket « Résolu » ou « Fermé » encore visible les garde.
6. Un message lié n'ouvre rien d'autre : ni le fil, ni la liste, ni les compteurs des conversations, ni les conversations des fiches clients et participants, ni la réponse, ni l'ajout à un ticket, ni un canal. Une note interne n'est jamais montrée par un ticket, même si un lien existait en base.
7. Temps réel : le canal personnel de l'agent affecté à une conversation ne reçoit les signaux de celle-ci (Q49 §2) que si cet agent peut encore la voir (permission et périmètre) et que son compte est actif.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q60), dans docs/01 (F10), docs/02 (R17, R19), docs/03 §4.3, docs/05 §3 et §6 et docs/06 §2, et suivie par la story 4.7. Aucun changement de données (docs/04). Elle reste à confirmer.

## Questions issues du découpage du Lot 5

Relevées le 24 décembre 2026 pendant le découpage de l'epic « Superviseurs et agents répartissent et suivent le travail de l'équipe » (`_bmad-output/initiative-sav-v1/tickets/epic-organisation-du-travail/`). En attendant la décision, les stories suivent les recommandations, la plus restrictive dès qu'un accès est en jeu.

### Q61 — Affectation des conversations et des tickets : droits, équipes et agents proposés, première ligne, effets

**Constat :** F11, R16, R17 et Q09 fixent un service partagé, l'historique des deux côtés et qui peut « s'affecter » ou « réaffecter ». Rien ne dit qui peut confier un élément encore non affecté à un collègue, vers quelles équipes un superviseur transfère, si un intervenant ou un observateur membre de l'équipe peut recevoir une conversation, ce qui arrive quand deux personnes prennent le même élément, ce que contient l'historique d'une réaffectation, ni si l'équipe par défaut posée à la réception (R26) compte comme une affectation. L'historique d'une conversation (docs/03 §3.2) n'a pas de contenu défini.

**Recommandation :**
1. Confier un élément non affecté à un collègue, ou ne changer que son équipe, demande le même droit que réaffecter : administrateur partout, superviseur dans ses équipes. L'agent et l'intervenant peuvent seulement « M'affecter » un élément sans responsable.
2. « Dans ses équipes » vaut pour l'équipe actuelle et pour l'équipe choisie : le superviseur doit être membre des deux. Un ticket qu'il voit seulement comme demandeur ou responsable ne se réaffecte pas. Une équipe étrangère est refusée avec « Choisissez une de vos équipes. ». Une conversation sans équipe n'est affectée que par l'accès global.
3. « M'affecter » garde l'équipe de l'élément et demande d'en être membre (R16), administrateur compris. Si l'élément a reçu un responsable entre-temps : « Cette conversation est déjà affectée à {nom}. » ou « Ce ticket est déjà affecté à {nom}. ». Deux réaffectations simultanées passent l'une après l'autre ; la dernière l'emporte.
4. Agent d'une conversation : membre actif de l'équipe qui a la permission de répondre, sinon « Cet agent ne peut pas traiter les conversations. ». Responsable d'un ticket : tout membre actif de l'équipe, comme à la création (Q55). « Personne en particulier » retire le responsable et garde l'équipe ; l'équipe ne se vide jamais.
5. Affecter ne change ni statut, ni priorité, ni échéance, ni non-lus, ni demandeur ; transférer une conversation ne transfère pas ses tickets, et inversement. Un élément fermé ou résolu s'affecte aussi. Une affectation identique n'écrit rien.
6. Désactiver un compte ou le retirer d'une équipe laisse ses éléments affectés ; un superviseur les réaffecte.
7. Historique : `conversation.assigned` et `ticket.assigned` portent `{"team_id": …, "user_id": …}` et, pour un changement, `"from": {"team_id": …, "user_id": …}`. La ligne ouverte de la table d'affectation est close (`unassigned_at`) et une nouvelle s'ouvre. L'équipe par défaut posée à la réception n'écrit ni ligne ni historique ; elle apparaît dans `from` à la première affectation.
8. Le panneau de contexte montre les 50 dernières actions dont la conversation est le sujet (affectation, fermeture, réouverture, priorité) ; réponses et notes se lisent déjà dans le fil. Phrases : « a affecté la conversation à {équipe} · {agent} », « a réaffecté le ticket de {ancien} à {nouveau} ».
9. Textes : « Affecter », « Réaffecter », « M'affecter », « Conversation affectée à {agent ou équipe}. », « Ticket {numéro} affecté à {agent ou équipe}. ».

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q61), dans docs/01 (F11), docs/02 (R16), docs/03 §3.2 et §4.3, docs/04 (`conversation_assignments`, `activity_logs`), docs/05 §3 et docs/06 §2, et suivie par les stories 5.1, 5.2 et 5.10. Elle reste à confirmer.

### Q62 — Notifications internes : destinataires, contenu, accès perdu, lecture

**Constat :** F15 cite une affectation, une mention, une réaffectation et, pour le demandeur, un changement de statut. Rien ne dit si une affectation à une équipe seule notifie ses membres, si l'ancien responsable est prévenu, si l'auteur se notifie lui-même, ce que montre une notification dont l'élément a quitté le périmètre, ce qui est enregistré, ni combien de temps.

**Recommandation :**
1. Destinataires : le nouveau responsable ; l'ancien responsable en cas de réaffectation ; le demandeur à chaque changement de statut ; le collègue mentionné (Q64). Une création avec responsable notifie ce responsable.
2. Jamais l'auteur de l'action, un compte désactivé ou un compte qui ne voit pas l'élément au moment de la notification (`visibleTo`). Un ancien responsable qui perd l'accès n'est donc pas notifié.
3. Une affectation à une équipe sans agent ne notifie personne : l'élément se trouve dans « Non affectés ». Une nouvelle conversation reçue par un bot non plus.
4. La table `notifications` garde le type et, dans `data`, seulement des identifiants (élément, auteur) et des valeurs d'enum (ancien et nouveau statut), jamais un texte, un titre ni un nom. La phrase est composée à l'affichage. Un même événement ne crée qu'une notification par destinataire, même relancé.
5. À l'affichage, le périmètre est recalculé. Élément devenu inaccessible : « Cet élément n'est plus accessible. », sans lien, numéro ni nom.
6. La cloche montre les 10 dernières, non lues en gras avec un point cyan, et « Tout marquer comme lu » ; `/notifications` les montre toutes, 50 par page. Ouvrir une notification la marque comme lue ; ouvrir l'élément par un autre chemin ne la marque pas. Liste vide : « Aucune notification. ».
7. Aucune suppression ni réglage en V1. Une notification qui échoue n'annule jamais l'action.
8. Le canal `user.{id}` reçoit `notification.created` avec le seul identifiant de la notification.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q62), dans docs/01 (F15), docs/02 (R17), docs/03 §10, docs/04 (`notifications`), docs/05 §6 et docs/06 §2, et suivie par la story 5.3. Elle reste à confirmer.

### Q63 — Temps réel des tickets et des affectations : canaux, événements, accès perdu

**Constat :** Q53 §6 place au Lot 5 la diffusion des événements de ticket sur `team.{id}.tickets` et `user.{id}`, sans dire qui s'abonne, quels événements partent, si un ticket est signalé sur le canal de sa conversation (que lisent des utilisateurs qui ne voient pas ce ticket), comment l'ancien responsable voit la ligne disparaître alors que Q60 §7 réserve son canal à ce qu'il voit encore, ni ce que montre un écran ouvert dont l'accès est perdu.

**Recommandation :**
1. `team.{id}.tickets` : accès global aux tickets, ou permission de voir les tickets et appartenance à l'équipe ; intervenant compris, compte désactivé refusé. Les règles de Q49 (charge mince, diffusion sans file, 300 ms, échec journalisé) s'appliquent.
2. Événements : `ticket.created`, `ticket.updated`, `ticket.status_changed`, `ticket.messages_added`, `ticket.comment_added`, `ticket.assigned`, avec `{type, id, ticketId}`, sur le canal de l'équipe et sur les canaux personnels du responsable et du demandeur, s'ils sont actifs et voient le ticket.
3. `conversation.assigned`, avec `{type, id, conversationId}`, part sur le canal de la conversation et sur ceux des équipes ancienne et nouvelle (ou `conversations.unrouted`).
4. Exception à Q60 §7 : au moment d'une réaffectation, l'ancienne équipe et l'ancien responsable actif reçoivent ce seul signal, sans contenu, pour que l'élément disparaisse de leur écran ; aucun signal suivant.
5. Rien d'un ticket ne part sur le canal de sa conversation. Pastilles et « Tickets de cette conversation » se rechargent sur les canaux de tickets de l'utilisateur, donc pour les seuls tickets qu'il voit.
6. Un rechargement garde vue, filtres, page, commentaire en cours et dialogue ouvert. Si l'élément ouvert n'est plus visible, l'interface revient à sa liste avec « Cet élément n'est plus accessible. ».
7. Sans connexion temps réel, la liste et le détail des tickets se rechargent toutes les 30 secondes. Un tag appliqué n'est pas diffusé.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q63), dans docs/01 (F10), docs/02 (R17), docs/03 §4.3, docs/05 §6 et docs/06 §2, et suivie par la story 5.4. Elle reste à confirmer.

### Q64 — Mentions internes : collègues proposés, stockage, limite

**Constat :** F14 et R18 demandent qu'une mention interne identifie un compte et crée une notification, dans une note comme dans un commentaire. Rien ne dit qui peut être mentionné : mentionner un collègue qui ne voit pas l'élément lui signalerait un contenu interdit. `message_mentions` ne sait rattacher une mention qu'à un message, pas à un commentaire de ticket.

**Recommandation :**
1. Mentionnables : les comptes actifs qui voient l'élément au moment de l'ajout (conversation pour une note, ticket pour un commentaire), sauf l'auteur. Une mention ne donne jamais d'accès. Un autre compte refuse l'ajout avec « Ce collègue n'a pas accès à cet élément. ».
2. Une mention se choisit dans le menu ouvert par `@`. Un `@` tapé sans choix reste du texte ; une mention dont le texte a été modifié n'est plus une mention. Le serveur vérifie que le texte à la position reçue est bien `@{nom}`.
3. Stockage dans `message_mentions` : `message_id` devient facultatif et `ticket_comment_id` facultatif est ajouté ; une contrainte impose exactement l'un des deux. Position et longueur en unités UTF-16, comme pour Telegram.
4. 20 mentions au plus par texte ; une seule notification par collègue et par texte, sans extrait du texte.
5. Renommer un compte ne réécrit pas les textes passés. Pas de mention d'équipe, ni dans la description d'un ticket.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q64), dans docs/01 (F14), docs/02 (R18), docs/03 §3.2 et §4.3, docs/04 (`message_mentions`) et docs/06 §2, et suivie par la story 5.5. Elle reste à confirmer.

### Q65 — Mentions Telegram : participants proposés, nom d'utilisateur ou identifiant

**Constat :** F14 permet de mentionner un participant « lorsque l'identité Telegram et les informations nécessaires sont disponibles », sans dire où, qui est proposé, ni quelle forme prend la mention d'une personne sans nom d'utilisateur, d'une personne partie, ou d'un texte modifié après le choix.

**Recommandation :**
1. Réponses à un groupe seulement ; dans une discussion privée, la mention est sans objet.
2. Proposés : les membres présents connus de l'application (sans date de départ), hors bots, triés par nom. Un autre participant refuse la réponse avec « Ce participant ne fait plus partie du groupe. ».
3. Avec un nom d'utilisateur fourni par Telegram : `@nom_utilisateur` dans le texte. Sans : le nom affiché, avec une entité `text_mention` portant l'identifiant Telegram. Aucun nom d'utilisateur n'est fabriqué.
4. Position et longueur calculées par le serveur en unités UTF-16 sur le texte réellement envoyé ; avec un fichier, elles portent sur la légende. Un texte qui ne correspond plus à la mention part en texte simple.
5. Les mentions sont enregistrées avec la réponse (`mention_type = telegram`) et renvoyées telles quelles par « Réessayer ». Si Telegram ignore une mention, la réponse reste envoyée.
6. 20 mentions au plus par réponse (« Mentionnez 20 participants au plus. »). Une mention Telegram ne crée aucune notification interne.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q65), dans docs/01 (F14), docs/02 (R18), docs/03 §3.2, docs/04 (`message_mentions`), docs/05 §5 et docs/06 §2, et suivie par la story 5.6. Elle reste à confirmer.

### Q66 — Tags et historique des fiches : nom, suppression, couleur, filtre, historique

**Constat :** F13 et Q15 disent qui gère et qui applique les tags. Rien ne fixe la longueur et l'unicité du nom, l'usage de `tags.color`, l'effet d'une suppression, un filtre par tag, ni si appliquer un tag entre à l'historique. L'historique des fiches clients est enregistré depuis le Lot 4 (Q54) mais n'est affiché nulle part, alors que docs/03 §11 le prévoit.

**Recommandation :**
1. Nom de 1 à 50 caractères, espaces de bord retirés, unique sans tenir compte de la casse. Erreurs : « Saisissez un nom. », « Le nom ne doit pas dépasser 50 caractères. », « Ce tag existe déjà. ».
2. Pas de choix de couleur en V1 : `tags.color` reste vide. Pas de filtre par tag ni de tag dans les listes : docs/03 §3.1 et §4.1 n'en prévoient pas.
3. Supprimer demande une confirmation qui indique le nombre d'éléments concernés ; le tag est retiré partout, aucun élément n'est supprimé.
4. Appliquer ou retirer demande la permission et, pour une conversation ou un ticket, le périmètre (404 sinon). Les fiches client et participant sont communes (Q04). Un tag ne change pas la date de modification d'un ticket.
5. Historique : `<sujet>.tag_added` et `<sujet>.tag_removed` sur l'élément, avec l'identifiant et le nom du tag au moment de l'action, pour rester lisible après une suppression. La suppression d'un tag n'écrit pas une ligne par élément. À la création d'un ticket, les tags choisis écrivent leurs lignes après `ticket.assigned`.
6. Les fiches client et participant affichent leurs 50 dernières actions, les plus récentes d'abord, à qui voit la fiche. Une modification y nomme les champs, jamais leurs valeurs (Q54).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q66), dans docs/01 (F13, F18), docs/03 §5, §8 et §11, docs/04 (`tags`, `activity_logs`) et docs/06 §2, et suivie par la story 5.7. Elle reste à confirmer.

### Q67 — Réponses prédéfinies : limites, insertion, suppression

**Constat :** F16 et Q14 fixent des textes partagés, gérés par les administrateurs et superviseurs. Rien ne dit les limites du titre et du texte, ce que devient une saisie déjà commencée quand on choisit une réponse, ni si le menu existe dans une note.

**Recommandation :**
1. Titre de 1 à 100 caractères, texte de 1 à 4 096 caractères (limite d'une réponse), sans variable ni mise en forme. Erreurs : « Saisissez un titre. », « Le titre ne doit pas dépasser 100 caractères. », « Saisissez un texte. », « Le texte ne doit pas dépasser 4 096 caractères. ».
2. Le texte choisi s'insère au curseur, sans jamais effacer la saisie ; les limites de la réponse et de la légende sont vérifiées à l'envoi (Q41, Q48).
3. Menu dans le seul onglet « Répondre sur Telegram », trié par titre, filtré sur le titre et le texte ; vide : « Aucune réponse prédéfinie. ».
4. Supprimer demande une confirmation et ne change aucun message envoyé. `created_by` et `updated_by` gardent les auteurs ; F18 ne demande pas d'historique pour ces textes.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q67), dans docs/01 (F16), docs/03 §9, docs/04 (`canned_responses`) et docs/06 §2, et suivie par la story 5.8. Elle reste à confirmer.

### Q68 — Tableau de bord : liens des chiffres, ordre des tâches, listes, observateur

**Constat :** F17 définit quatre chiffres dans le périmètre et EXPERIENCE.md fait de chacun un lien vers « la liste filtrée correspondante ». Or la liste des conversations n'a ni filtre de statut ni filtre de priorité, et aucune vue des tickets ne montre à un non-administrateur tout son périmètre (« Tous » est réservée à l'accès global, Q53) : les chiffres ne correspondraient pas aux listes. F17 et docs/03 §2 donnent deux ordres différents pour « Mes tâches », et rien ne dit ce que voit un observateur.

**Recommandation :**
1. La liste des conversations accepte dans l'URL et dans ses menus `statut` (`open`, `closed`) et `priorite` (une ou plusieurs valeurs séparées par des virgules). Sans filtre, elle montre tout, comme aujourd'hui.
2. La liste des tickets propose, à qui n'a pas l'accès global, la vue « Tout mon périmètre » (`vue=perimetre`), soit exactement `Ticket::visibleTo`. Elle ne montre rien de nouveau ; « Tous » reste réservée à l'accès global.
3. « Mes tâches » : tickets nouveaux, ouverts ou en attente dont l'utilisateur est responsable, en retard d'abord, puis par priorité décroissante, puis par échéance la plus proche (sans échéance à la fin), puis du plus ancien au plus récent.
4. « Mes demandes » : tickets en cours créés par l'utilisateur et dont il n'est pas responsable, y compris sans responsable. « Mes conversations » : conversations ouvertes dont il est l'agent, par dernier message.
5. Chaque liste montre 10 lignes, son total et un lien vers la liste complète.
6. Les chiffres de l'intervenant : ses tickets en cours, en retard, de priorité urgente, et les tickets en cours sans responsable de ses équipes. L'observateur voit les quatre chiffres, sans les listes de travail.
7. Le tableau de bord se recharge sur les signaux des canaux déjà suivis (Q49, Q63), toutes les 30 secondes sans connexion.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q68), dans docs/01 (F17), docs/03 §2, §3.1 et §4.1 et docs/06 §2, et suivie par la story 5.9. Elle reste à confirmer.

### Q69 — Charge de l'équipe : éléments comptés, anciens membres, liens, tickets libres

**Constat :** Q22 et docs/03 §12 fixent les colonnes et les droits. Rien ne dit si la charge d'un membre de deux équipes compte les deux, ce que deviennent les éléments d'un compte désactivé ou retiré de l'équipe, comment ouvrir la liste « haute ou urgente » alors que le filtre n'accepte qu'une priorité, ni quels tickets non affectés sont listés.

**Recommandation :**
1. Une ligne compte les seuls éléments de l'équipe choisie affectés au membre. Ce que le superviseur ne peut pas suivre dans une autre équipe n'apparaît pas.
2. Lignes : tous les membres actifs, par nom, même à zéro ; plus tout compte désactivé (« Compte désactivé ») ou retiré (« Ancien membre ») qui garde des éléments en cours de l'équipe, pour que rien ne reste caché. On ne peut rien leur affecter.
3. Conversations ouvertes : « — » pour qui ne peut pas répondre. Tickets : nouveau, ouvert, en attente ; « haute ou urgente » et « en retard » portent sur ces trois statuts.
4. Chaque nombre ouvre la liste limitée à l'équipe et au membre, avec les filtres correspondants (« Mon équipe » pour un superviseur, « Tous » avec l'accès global). Le filtre `priorite` des tickets accepte plusieurs valeurs séparées par des virgules ; les anciens liens restent valides.
5. Tickets non affectés : ceux de l'équipe, en cours et sans responsable, dans l'ordre de « Mes tâches » (Q68), 50 au plus avec le total. « Affecter à… » propose les membres actifs et suit Q61.
6. Équipe dans l'URL (`equipe`) ; une équipe non permise répond « introuvable ». Superviseur sans équipe : « Vous n'êtes membre d'aucune équipe. ».

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q69), dans docs/01 (F17), docs/03 §4.1 et §12 et docs/06 §2, et suivie par la story 5.10. Elle reste à confirmer.

## Questions issues de la story 5.1

### Q70 — Affectation des conversations : droits à l'écriture, agent devenu indisponible, textes, historique

**Constat :** Q61 fixe qui affecte quoi, mais ne dit pas ce que voit un superviseur dont le périmètre tient à sa seule qualité d'agent de la conversation, ce qui se passe si la conversation change d'équipe pendant que le dialogue est ouvert, comment afficher un responsable désactivé ou retiré de l'équipe, les textes du dialogue, ni les phrases d'une réaffectation, d'une fermeture ou d'un changement de priorité.

**Recommandation :**
1. Conversation visible mais dont l'équipe actuelle n'est pas une équipe du superviseur : « Affecter » est masqué et la demande directe reçoit 403. « Choisissez une de vos équipes. » ne concerne que l'équipe choisie.
2. Les droits sont revérifiés sous verrou, sur l'état réel. Conversation sortie du périmètre entre-temps : 404 ; équipe actuelle devenue étrangère : 403 ; sinon la demande s'applique et remplace la valeur en place à cet instant.
3. Une demande identique est reconnue avant le contrôle de l'agent : un responsable désactivé ou retiré reste en place sans erreur. Elle n'affiche aucune confirmation. « M'affecter » sur une conversation déjà à soi est une demande identique.
4. Si le responsable en place ne peut plus être choisi, le dialogue présélectionne « Personne en particulier » et affiche « {nom} ne peut plus recevoir cette conversation. ». Changer d'équipe remet « Personne en particulier ».
5. Textes : titre « Affecter la conversation », boutons « Annuler » et « Enregistrer », erreur « Choisissez une équipe. ». « M'affecter » est dans l'en-tête, pas dans le dialogue. La confirmation nomme l'agent, sinon l'équipe.
6. `from` est absent si la conversation n'avait ni équipe ni responsable. Une seule ligne ouverte par conversation est garantie par la base.
7. Phrases : « a affecté la conversation à {équipe} · {agent} » (ou « à {équipe} ») ; si elle avait un responsable, « a réaffecté la conversation de {équipe} · {agent} à {équipe} · {agent} » ; « a fermé la conversation », « a rouvert la conversation », « a changé la priorité de {ancienne} à {nouvelle} ». Vide : « Aucune action enregistrée. ». Les noms sont les noms actuels, visibles de qui voit la conversation, même pour une équipe étrangère.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q70), dans docs/01 (F11, F18), docs/02 (R16), docs/03 §3.2, docs/04 (`conversation_assignments`, `activity_logs`), docs/05 §3 et docs/06 §2, et suivie par la story 5.1. Elle reste à confirmer.

### Q71 — Affectation des tickets : bouton et dialogue, ancien responsable, événement à la création, raccourcis clavier

**Constat :** Q61 et Q70 fixent les droits et l'historique, avec des textes écrits pour les conversations. Rien ne dit quand le bouton d'un ticket s'intitule « Réaffecter », quels sont ses textes, si un observateur peut devenir responsable, qui garde l'accès après une réaffectation, si la création d'un ticket publie aussi l'événement d'affectation, si la base garantit une seule ligne ouverte par ticket, ce que fait `A` pour qui peut seulement « M'affecter », ni quels raccourcis montre l'aide.

**Recommandation :**
1. Les règles de Q70 §1 à §4, §6 et §7 valent pour les tickets : droit sur l'équipe actuelle et sur l'équipe choisie, revérification sous verrou, demande identique silencieuse, `from`. Un ticket vu seulement comme demandeur ou responsable : « Affecter » et « Réaffecter » masqués, demande directe 403.
2. Le bouton et le titre disent « Réaffecter » et « Réaffecter le ticket » quand le ticket a un responsable, sinon « Affecter » et « Affecter le ticket ». Mêmes champs, boutons et erreurs que pour une conversation. Responsable qui ne peut plus être choisi : « {nom} ne peut plus recevoir ce ticket. ».
3. Le responsable peut être tout membre actif de l'équipe, observateur compris (Q61 §4) ; son rôle décide seul de ce qu'il peut faire du ticket.
4. « M'affecter » demande l'une des deux permissions de s'affecter un ticket, et toujours d'être membre de l'équipe du ticket.
5. Accès après une réaffectation : l'ancien responsable garde le ticket s'il est membre de la nouvelle équipe, demandeur, ou s'il a l'accès global ; sinon il reçoit aussitôt 404 pour le ticket, ses messages liés et leurs fichiers. Le nouveau responsable et la nouvelle équipe y accèdent aussitôt, historique et commentaires antérieurs compris, sans accès à la conversation.
6. Phrases : « a réaffecté le ticket de {équipe} · {agent} à {équipe} · {agent} » si le ticket avait un responsable, sinon « a affecté le ticket à {équipe} · {agent} » (ou « à {équipe} »).
7. La création d'un ticket ne publie que « ticket créé » ; l'événement d'affectation part des seules affectations suivantes. Le responsable choisi à la création est notifié (Q62 §1) à partir de l'événement de création, sans doublon.
8. Un index unique partiel garantit une seule ligne ouverte par ticket, comme pour les conversations.
9. `A` ouvre le dialogue sur une conversation ou un ticket ouvert que l'utilisateur peut affecter ; sinon il ne fait rien, même pour qui voit « M'affecter » : une touche seule n'enregistre jamais rien.
10. `?` ouvre « Raccourcis clavier » depuis toute page de l'application, avec les seuls raccourcis utiles à l'utilisateur sur cette page, et un bouton « Fermer ». Aucun raccourci n'agit dans un champ, un menu ou quand un dialogue est ouvert. `J` et `K` restent propres aux conversations.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q71), dans docs/01 (F11), docs/02 (R16, R17), docs/03 §3.2 et §4.3, docs/04 (`ticket_assignments`), docs/05 §3 et docs/06 §2, et suivie par la story 5.2. Elle reste à confirmer.

## Questions issues de la story 5.3

### Q72 — Notifications internes : déclenchement, doublons, textes, élément inaccessible, cloche

**Constat :** Q62 fixe les destinataires et le contenu enregistré. Rien ne dit si un changement d'équipe qui garde le responsable le notifie, ce qui distingue un événement relancé d'une seconde affectation identique, les phrases affichées, ce que fait un clic quand l'accès vient d'être perdu, comment une notification inaccessible devient lue, ni ce que charge la cloche.

**Recommandation :**
1. Une affectation notifie seulement quand le responsable change. Changer l'équipe en gardant le responsable ne notifie personne. Retirer le responsable sans en choisir un autre notifie l'ancien.
2. Chaque événement reçoit un identifiant à sa publication, conservé par les relances ; la base refuse deux notifications du même événement pour le même destinataire. Deux affectations identiques successives restent deux événements.
3. Le compte et l'accès sont vérifiés au moment où la notification est créée. Le responsable choisi à la création d'un ticket est celui en place à la publication de l'événement ; l'auteur est le demandeur.
4. Trois tentatives. Un échec est journalisé avec le type et des identifiants, jamais le message de l'erreur ; l'action reste enregistrée, même si la file est indisponible.
5. Phrases : « {auteur} vous a affecté la conversation {nom} », « {auteur} vous a retiré la conversation {nom} », les mêmes avec « le ticket {numéro} », et « {auteur} a changé le statut du ticket {numéro} de {ancien} à {nouveau} ». Dessous, le titre du ticket ou le sujet du groupe, et la date. Les noms sont les noms actuels. L'ancien responsable n'apprend pas ici le nom du nouveau.
6. Une notification dont l'élément est inaccessible, ou d'un type inconnu, ne montre que « Cet élément n'est plus accessible. » et la date, et ne s'ouvre pas. Elle compte dans le point cyan tant qu'elle n'est pas lue ; « Tout marquer comme lu » la marque lue. Si l'accès est perdu entre l'affichage et le clic, elle est marquée lue et la page des notifications s'affiche.
7. « Notifications » dans la navigation ouvre la cloche, dont la liste se charge à l'ouverture ; le point cyan est présent sur chaque page. « Voir toutes les notifications » mène à la page. « Tout marquer comme lu » n'apparaît que s'il reste une notification non lue, dans la cloche comme sur la page.
8. Aucune permission particulière : tout compte actif lit ses propres notifications.
9. Sans connexion temps réel, le point et la page se rechargent toutes les 30 secondes, comme le reste (Q49). Ni son, ni message éphémère.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q72), dans docs/01 (F15), docs/02 (R17), docs/03 §10, docs/04 (`notifications`), docs/05 §6 et docs/06 §2, et suivie par la story 5.3. Elle reste à confirmer.

## Questions issues de la story 5.4

### Q73 — Temps réel des tickets : identifiant porté, dernier signal, retour à la liste, écrans suivis

**Constat :** Q63 fixe les canaux, les événements et le message d'accès perdu. Rien ne dit ce que désigne `id` pour chaque événement, si l'ancien responsable reçoit le dernier signal quand son rôle ne lui permet plus de voir ce type d'élément, quand l'écran revient à la liste, ce que deviennent alors une saisie et les filtres, ce que montre un dialogue ouvert pendant qu'un collègue modifie le ticket, ni sur quels écrans le compteur « Tickets » suit en direct.

**Recommandation :**
1. `id` : le commentaire pour `ticket.comment_added` ; sinon le ticket ou la conversation. Les messages ajoutés ne sont pas énumérés. La création d'un ticket ne diffuse que `ticket.created` (Q71 §7).
2. Dernier signal d'une réaffectation (Q63 §4) : l'ancienne équipe, et l'ancien responsable s'il est actif et si son rôle a encore la permission de voir ce type d'élément, même s'il ne voit plus celui-ci. Le nouveau responsable et le demandeur ne sont avertis que s'ils sont actifs et voient l'élément.
3. Retour à la liste : seulement quand un rechargement en direct ou de secours répond « introuvable » pour l'élément encore affiché. La page quittée est remplacée dans l'historique du navigateur. La liste des conversations garde ses filtres et sa page ; celle des tickets s'ouvre sur la vue par défaut. Une saisie en cours est abandonnée : l'élément ne peut plus la recevoir. Un rôle qui perd la permission garde la page « Vous n'avez pas accès à cette page. » (Q49 §4).
4. Un dialogue ouvert garde les valeurs de son ouverture ou de la saisie ; l'enregistrement suit les règles existantes, la dernière écriture l'emporte. Un dialogue ou un champ dont l'utilisateur vient de perdre le droit disparaît.
5. Une liste dont la dernière page se vide en direct passe à la dernière page existante.
6. Suivent en direct : la liste et le détail des tickets, l'écran des conversations (pastilles, « Tickets de cette conversation »), et le compteur « Tickets » sur ces écrans. Ailleurs, le compteur et les tickets d'une fiche client se mettent à jour au chargement suivant.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q73), dans docs/01 (F10), docs/02 (R17), docs/03 §4.3, docs/05 §6 et docs/06 §2, et suivie par la story 5.4. Aucun changement de données (docs/04). Elle reste à confirmer.

## Questions issues de la story 5.5

### Q74 — Mentions internes : menu, homonymes, texte modifié, ordre des refus, phrases

**Constat :** Q64 fixe les collègues mentionnables, le stockage et la limite. Rien ne dit quand le menu s'ouvre, comment distinguer deux homonymes, ce qui rend le texte d'une mention « modifié », ce qui arrive si le compte est renommé pendant la saisie, quel contrôle passe en premier, les phrases des notifications, ni le texte du refus d'une note illisible.

**Recommandation :**
1. Le menu s'ouvre sur un `@` en début de texte ou précédé d'un caractère qui n'est ni une lettre, ni un chiffre, ni `_` (une adresse e-mail ne l'ouvre pas). Il filtre sur une partie du nom, sans tenir compte de la casse ni des accents, et se ferme sans résultat ; `Entrée` ajoute alors une ligne. `Ctrl + Entrée` ajoute toujours le texte.
2. La liste est triée par nom et lue à l'ouverture du menu. Elle n'est donnée qu'à qui peut ajouter la note ou le commentaire. Un observateur qui voit l'élément est mentionnable. Deux homonymes proposés sont distingués par le nom de leurs équipes. Quand leurs équipes sont les mêmes, ou qu'ils n'en ont aucune, le libellé de leur rôle s'ajoute.
3. Ordre des contrôles : le nombre (plus de 20, répétitions comprises), puis les comptes, puis le texte. Un compte inconnu, désactivé, hors du périmètre ou l'auteur lui-même, ainsi qu'une mention mal formée, refusent l'ajout avec « Ce collègue n'a pas accès à cet élément. », sans dire lequel de ces cas s'applique.
4. Une mention reste une mention si le texte à sa position est exactement `@{nom actuel du compte}` et ne touche ni lettre, ni chiffre, ni `_` avant ou après. Sinon l'ajout réussit et elle reste du texte, sans notification ; c'est aussi le cas si le compte vient d'être renommé. Une mention effacée puis rétablie doit être rechoisie.
5. Dans le texte, la mention s'affiche en gras, sans lien. Après un renommage, l'ancien nom reste affiché (Q64 §5).
6. Notifications : types `conversation.mentioned` et `ticket.mentioned`. Phrases : « {auteur} vous mentionne dans une note de la conversation {nom} » et « {auteur} vous mentionne dans un commentaire du ticket {numéro} ». Elles ouvrent la conversation ou le ticket, sans aller jusqu'au texte. Le reste suit Q72.
7. Une note qui contient un octet nul ou un texte illisible est refusée avec « Saisissez une note. », comme un commentaire avec « Saisissez un commentaire. ».
8. La liste du menu s'intitule « Collègues » ; les lecteurs d'écran entendent « 1 collègue proposé » ou « {n} collègues proposés ».

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q74), dans docs/01 (F14), docs/02 (R18), docs/03 §3.2, §4.3 et §10, docs/04 (`message_mentions`, `notifications`), docs/05 §3 et docs/06 §2, et suivie par la story 5.5. Elle reste à confirmer.

## Questions issues de la story 5.6

### Q75 — Mentions Telegram : membres connus, nom inséré, homonymes, refus, affichage

**Constat :** Q65 fixe qui est proposé et la forme de la mention. Rien ne dit quoi faire quand l'application ne connaît pas tous les membres, quand un nom contient `@` (Telegram y verrait le nom d'utilisateur d'un autre compte), quand deux participants portent le même nom, quand une mention arrive pour une discussion privée, ni comment la mention s'affiche.

**Recommandation :**
1. Seuls les membres déjà vus par l'application (message, arrivée ou changement de statut) sont proposés : la Bot API ne donne pas la liste des membres. Le compte de service « Telegram » (777000) n'est ni proposé ni accepté.
2. Sans nom d'utilisateur, le nom inséré est le nom affiché, sans `@`, les espaces et retours à la ligne ramenés à un espace. Sans nom visible, c'est « Participant », sans l'identifiant. Pour la même raison, l'insertion d'un tel nom absorbe tout `@` placé juste devant ; un `@` tapé ensuite devant ce nom refuse la réponse avec « Retirez le « @ » placé devant le nom mentionné. », sans rien enregistrer, au lieu de l'envoyer en texte simple.
3. Le menu suit Q74 §1 et se filtre sur le nom ou le nom d'utilisateur. Il montre le nom, puis `@nom_utilisateur` ou « sans nom d'utilisateur » ; pour des homonymes sans nom d'utilisateur, « ID {identifiant Telegram} » s'ajoute. Titre : « Participants » ; lecteurs d'écran : « 1 participant proposé » ou « {n} participants proposés ».
4. Contrôles dans l'ordre : droits, nombre, forme, participants, puis texte. Une mention mal formée, un participant inconnu, parti, bot ou d'un autre groupe, et toute mention dans une discussion privée, refusent la réponse avec « Ce participant ne fait plus partie du groupe. », sans rien enregistrer.
5. Le texte suit Q74 §4 : exactement `@nom_utilisateur` ou le nom actuel, sans lettre, chiffre ni `_` collé ; sinon il part en texte simple.
6. « Réessayer » ne revérifie pas la présence : même texte, mêmes entités, même si la personne est partie ou a changé de nom d'utilisateur.
7. La mention s'affiche en gras dans la réponse envoyée, comme dans une note (Q74 §5).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q75), dans docs/01 (F14), docs/02 (R18), docs/03 §3.2, docs/04 (`message_mentions`), docs/05 §5 et docs/06 §2, et suivie par la story 5.6. Elle reste à confirmer.

## Questions issues de la story 5.7

### Q76 — Tags : historique des participants, phrases, tag supprimé, nombre d'utilisations, textes

**Constat :** Q66 fixe le nom, la suppression et l'historique des tags. Rien ne dit si la liaison d'une identité apparaît aussi sur la fiche participant, comment les lignes d'historique sont rédigées, ce qui se passe quand le tag choisi vient d'être supprimé, ce que compte le « nombre d'utilisations » pour un superviseur, ni les autres textes.

**Recommandation :**
1. Comme pour une conversation (Q61), une fiche n'affiche que les lignes dont elle est le sujet : la liaison d'une identité est sur la fiche client, la fiche participant ne montre pour l'instant que ses tags.
2. Phrases : « a ajouté le tag « X » », « a retiré le tag « X » » ; fiche client : « a créé la fiche », « a modifié le nom et le téléphone » (les champs changés), « a lié l'identité {nom} », « a délié l'identité {nom} », avec le nom actuel du participant.
3. Ajouter un tag inconnu ou supprimé est refusé avec « Choisissez un tag de la liste. » ; à la création d'un ticket, toute la création est refusée. Retirer un tag déjà absent réussit sans rien écrire.
4. Le nombre d'utilisations couvre toute l'entreprise, y compris les éléments hors du périmètre du superviseur : ce n'est qu'un nombre.
5. Messages : « Tag créé. », « Tag enregistré. », « Tag supprimé. » ; aucun à l'ajout ou au retrait sur un élément. Confirmation : « Le tag {nom} sera retiré des {n} éléments qui le portent. », « Le tag {nom} sera retiré de l'élément qui le porte. » ou « Aucun élément ne porte ce tag. ». États vides : « Aucun tag. » et « Aucun autre tag. ». Dans le menu, un agent lit « Seuls les administrateurs et superviseurs créent des tags. ».

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q76), dans docs/01 (F13, F18), docs/03 §3.2, §4.2, §5, §8 et §11, docs/04 (`activity_logs`) et docs/06 §2, et suivie par la story 5.7. Elle reste à confirmer.

## Questions issues de la story 5.8

### Q77 — Réponses prédéfinies : espaces, sélection, titres en double, auteur, filtre, messages, mentions

**Constat :** Q67 fixe les limites, l'insertion au curseur et la suppression. Rien ne dit si un espace est ajouté autour du texte inséré, ce que devient un texte sélectionné, si deux réponses peuvent porter le même titre, si le dernier auteur est affiché, comment le filtre compare, ni les messages.

**Recommandation :**
1. Le texte s'insère exactement tel qu'enregistré, sans espace ni retour à la ligne ajouté.
2. Il s'insère après le texte sélectionné, qui reste.
3. Deux réponses peuvent porter le même titre : le menu montre aussi le texte.
4. Le dernier auteur est enregistré mais pas affiché.
5. Le filtre ignore la casse et les accents, comme le menu « @ ».
6. Messages : « Réponse insérée : relisez puis envoyez. », « Réponse créée. », « Réponse enregistrée. », « Réponse supprimée. ».
7. Un `@` contenu dans le texte inséré n'ouvre pas le menu des participants ; un `@` tapé ensuite l'ouvre.
8. Une mention déjà choisie reste dans le brouillon et se décale. Si le texte inséré lui colle une lettre, un chiffre ou `_`, elle part en texte simple, comme à la saisie (Q75 §5).

**Décision :**
Ok reco si pertinent et suit les bonnes pratiques des focntionnements des meilleurs apps

**Report :** la recommandation est inscrite, avec le renvoi (Q77), dans docs/01 (F16), docs/03 §9, docs/04 (`canned_responses`) et docs/06 §2, et suivie par la story 5.8. Recommandation confirmée le 25 décembre 2026.

## Questions issues de la story 5.9

### Q78 — Tableau de bord : ordre des autres listes, lien « Mes demandes », lecture seule, textes, vue partagée, filtres combinés

**Constat :** Q68 fixe les chiffres, l'ordre de « Mes tâches » et les listes de 10 lignes. Rien ne dit l'ordre de « Mes demandes » et de « Non affectés dans mon équipe », ce qu'ouvre le lien de « Mes demandes » (la vue du même nom contient aussi les tickets que l'utilisateur s'est affectés), qui est « en lecture seule » sans nommer un rôle, les textes, ni ce que devient `vue=perimetre` ouverte avec l'accès global.

**Recommandation :**
1. « Mes demandes » et « Non affectés dans mon équipe » suivent l'ordre de « Mes tâches » : le plus pressé en tête.
2. Le lien de « Mes demandes » ouvre la vue « Mes demandes » filtrée sur les statuts nouveau, ouvert et en attente. Elle peut compter plus de tickets que le tableau de bord : ceux que l'utilisateur s'est affectés. La vue ne change pas.
3. « Non affectés dans mon équipe » n'apparaît qu'à qui ne voit pas les conversations (Q21), avec 10 lignes, le total et le lien. « Mes demandes » apparaît aussi pour lui.
4. Est en lecture seule qui ne peut ni répondre ni changer le statut d'un ticket. À la place des listes : « Lecture seule » et « Vous consultez les conversations et tickets de votre périmètre sans pouvoir agir. ».
5. Chiffres : « Conversations ouvertes », « Non affectées », « Urgentes », « Tickets ouverts » ; sinon « Mes tickets ouverts », « En retard », « Urgents », « Non affectés (équipe) ». Lien des listes : « Tout voir ». Listes vides : « Aucune conversation affectée. », « Aucune demande en cours. », « Aucun ticket non affecté. ».
6. `vue=perimetre` ouverte avec l'accès global affiche « Tous » : ce sont les mêmes tickets, et un lien partagé reste utile.
7. « Non affectées » garde son sens (ouvertes et sans agent, Q01) : combinée avec le statut « Fermée », la liste est vide.

**Décision :**
ok reco

**Report :** la recommandation est inscrite, avec le renvoi (Q78), dans docs/01 (F17), docs/03 §2, §3.1 et §4.1 et docs/06 §2, et suivie par la story 5.9. Recommandation confirmée le 25 décembre 2026.

## Questions issues de la story 5.10

### Q79 — Charge de l'équipe : lien d'un ancien membre, ticket déjà pris, zéro, total, textes

**Constat :** Q69 fixe les lignes, les nombres et leurs liens. Mais Q59 ignore un agent hors de l'équipe choisie : le lien d'un « Ancien membre » ouvrirait tous les tickets de l'équipe. Rien ne dit non plus ce que fait la réaffectation, qui remplace le responsable en place (Q70), quand le ticket affiché comme libre vient d'être pris, si un zéro est un lien, ce que montre un membre qui ne peut pas répondre mais garde des conversations, ni les textes.

**Recommandation :**
1. Liste des tickets : un agent hors de l'équipe choisie reste accepté, et proposé dans le menu « Agent », tant qu'il est responsable d'au moins un ticket visible de cette équipe, quel que soit son statut, ou d'une conversation ouverte visible de celle-ci : le lien d'un ancien membre qui ne garde que des conversations ouvre ainsi une liste de tickets vide, et non tous ceux de l'équipe. Sinon il est ignoré, comme aujourd'hui (Q59).
2. Une affectation depuis la charge ne vaut que pour un ticket sans responsable, vérifié sous verrou : « Ce ticket est déjà affecté à {nom}. », même si c'est le membre choisi. « Affecter » et « Réaffecter » sur la page du ticket ne changent pas (Q70, Q71).
3. Chaque nombre est un lien, zéro compris. La barre est suivie du total des tickets en cours du membre, lui aussi un lien.
4. « — » dans « Conversations » pour qui ne peut pas répondre, même s'il garde des conversations d'un ancien rôle : elles se retrouvent par le filtre « Agent » des conversations.
5. Un compte désactivé porte « Compte désactivé », même s'il n'est plus membre. Un compte actif retiré de l'équipe porte « Ancien membre ». Conversations ouvertes et tickets en cours comptent comme éléments gardés.
6. Choisir un membre dans « Affecter à… » affecte aussitôt, sans bouton de confirmation ; la confirmation est celle d'une affectation (Q61 §9).
7. `equipe` inconnue, illisible ou non permise : « introuvable ». Si l'équipe affichée sort du périmètre pendant que l'écran est ouvert, retour à `/charge` avec « Cet élément n'est plus accessible. » (Q73 §3).
8. Textes : colonnes « Membre », « Conversations », « Nouveaux », « Ouverts », « En attente », « Haute / urgente », « En retard », « Charge » ; carte « Tickets non affectés · {équipe} » avec le total et « Tout voir ». Vides : « Aucun membre dans cette équipe. », « Tous les tickets de l'équipe sont affectés. », et, pour l'accès global sans aucune équipe créée, « Aucune équipe pour l'instant. ».

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q79), dans docs/01 (F17), docs/03 §4.1 et §12 et docs/06 §2, et suivie par la story 5.10. Elle reste à confirmer.

## Questions issues du découpage du Lot 6

Relevées le 26 décembre 2026 pendant le découpage de l'epic « L'application V1 tourne en production et se restaure après incident » (`_bmad-output/initiative-sav-v1/tickets/epic-exploitation-production/`). En attendant la décision, les stories suivent les recommandations, la plus prudente dès qu'une donnée ou un secret est en jeu.

### Q80 — Mise en ligne : serveur, domaine, certificat, secrets, recette

**Constat :** docs/05 §8 demande un VPS, un nom de domaine et un certificat, sans dire qui les fournit, d'où vient le certificat, qui peut joindre l'application, où vivent les secrets, ni s'il faut une préproduction (le socle d'architecture laisse ce point à confirmer).

**Recommandation :**
1. Le responsable du projet loue un VPS conforme à docs/05 §8, chez le fournisseur de son choix, et réserve un sous-domaine dédié, par exemple `sav.<domaine de l'entreprise>`, dont l'enregistrement A pointe vers ce serveur.
2. Certificat gratuit Let's Encrypt, obtenu et renouvelé automatiquement par certbot dans un conteneur lancé à la demande. Le port 80 ne sert qu'à cette validation et à la redirection vers HTTPS.
3. Ports ouverts : 80 et 443, plus SSH par clé, sans mot de passe. L'application est joignable de partout, sans filtre d'adresse IP : Telegram doit atteindre le webhook, et les pages restent protégées par la connexion.
4. Les secrets (clé d'application, base, Reverb) sont générés sur le serveur, dans un `.env` lisible par son seul propriétaire. Le responsable en garde une copie dans son gestionnaire de mots de passe. Aucun secret ne passe par Git, GitHub ou une conversation avec un agent IA.
5. Pas de préproduction : la pile de production démarrée en local, avec un certificat autosigné, sert de répétition.
6. Recette sur le serveur avec le bot de test (Q07), puis ouverture sur une base vide avec le bot de l'entreprise. Le bot de test est ensuite rendu au développement, sans webhook.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q80), dans docs/05 §7 à §10 et §13 et docs/06 (Lot 6 et §2), et suivie par les stories 6.1, 6.5 et 6.6. Aucun changement dans docs/01 à 04. Elle reste à confirmer.

### Q81 — Sauvegardes et restauration : outil, destination, rétention, clés, réponses en attente

**Constat :** docs/05 §11 demande une sauvegarde quotidienne, une copie externe, une rétention documentée et un test de restauration, sans fixer d'outil, de fournisseur, de durée ni de chiffrement. Rien ne dit ce que deviennent, après une restauration, les réponses encore `pending` au moment de la sauvegarde : les renvoyer pourrait envoyer deux fois un message (R10).

**Recommandation :**
1. Chaque nuit à 02:00, heure de Madagascar : `pg_dump` de la base, puis les pièces jointes. La perte maximale est donc d'un jour. Une sauvegarde de plus précède chaque mise à jour (Q83).
2. Outil : `restic`, logiciel libre qui chiffre avant l'envoi. La sauvegarde est lancée par le scheduler existant, avec `restic` et le client PostgreSQL 18 dans l'image de l'application : ni service ni image de plus, rien à installer sur le serveur. Un passage de 02:00 manqué (serveur arrêté) n'est pas rattrapé ; `sav:health` le signale.
3. Destination : un stockage compatible S3 ou SFTP, chez un autre fournisseur que celui du VPS, au choix du responsable.
4. Rétention : 7 sauvegardes quotidiennes, 4 hebdomadaires, 3 mensuelles.
5. La clé de chiffrement des sauvegardes et la clé d'application sont gardées hors du serveur (Q80). Sans la première, aucune sauvegarde ne s'ouvre ; sans la seconde, les tokens des bots sont à saisir de nouveau. Le `.env` n'est pas dans la sauvegarde.
6. La restauration vise une base vide ; sur une base qui contient des données, elle demande une confirmation explicite.
7. Avant de relancer les workers, la restauration vide les files Redis et passe chaque réponse `pending` en échec « Envoi incertain » : l'agent vérifie dans Telegram, puis décide.
8. Les messages reçus depuis la dernière sauvegarde ne reviennent pas : Telegram ne renvoie pas un message déjà accepté. Ils restent lisibles dans Telegram. Après une restauration, l'administrateur lance « Vérifier la connexion » sur chaque bot.
9. Une restauration de contrôle a lieu avant l'ouverture, puis tous les trois mois, sur une pile isolée qui ne peut pas joindre Telegram.
10. La base et les pièces jointes forment un seul instantané : il existe complet ou pas du tout. Un instantané auquel des fichiers manquent est aussitôt supprimé et la sauvegarde est en échec. Après un échec, aucun nettoyage : une sauvegarde complète ne disparaît qu'après une plus récente.
11. Les jours, semaines et mois de la rétention sont ceux de Madagascar ; chacun garde sa dernière sauvegarde, et une sauvegarde compte pour plusieurs règles (14 au plus). Un nettoyage en échec ne fait pas de la sauvegarde un échec.
12. `sav:health` signale une dernière réussite de plus de 26 h, l'absence de réussite, et un échec survenu depuis la dernière réussite.
13. Le dépôt est créé une seule fois, à la main (`restic init`) : une création automatique cacherait une adresse fausse derrière un dépôt vide.
14. La destination et la clé ne sont pas exigées au démarrage de la pile ; `sav:health` reste en défaut tant qu'elles manquent. Seul le service `scheduler` les reçoit.
15. Une base est vide quand elle n'a aucune table ; sinon la restauration demande `--overwrite`. Elle refuse aussi une base qu'un service utilise. La base est préparée à côté, les réponses en attente y passent « Envoi incertain », les files Redis sont vidées, puis elle prend la place de l'ancienne d'un seul coup : la base en service ne porte à aucun moment une réponse restaurée encore en attente. Les fichiers présents en plus sont gardés. Une seule restauration à la fois : une seconde est refusée avant tout changement (« Une restauration est déjà en cours. »).
16. Le marquage ne produit ni notification ni événement ; la commande affiche le nombre de réponses marquées.
17. La clé de chiffrement et les secrets du stockage vivent dans le `.env` du serveur, nécessaires chaque nuit. Sur une pile de contrôle, `RESTIC_REPOSITORY` est vidé avant le démarrage des services : sinon elle se sauvegarderait dans le vrai dépôt et en chasserait les bonnes sauvegardes.
18. Limites acceptées : pendant une sauvegarde, l'export de la base reste non chiffré dans le conteneur `scheduler`, aussi privé que le volume de PostgreSQL ; un fichier en double supprimé pendant sa lecture fait échouer la sauvegarde, à relancer ; après une restauration, les fichiers reçus encore en attente sont redemandés à Telegram, une lecture et non un envoi.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q81), dans docs/02 (R10), docs/05 §7, §9, §10 et §11 et docs/06 (Lot 6 et §2), et suivie par les stories 6.3 et 6.6. Aucun changement dans docs/01, 03 et 04. Elle reste à confirmer.

### Q82 — Exploitation : reprise du travail perdu, contrôle d'état, alertes, journaux, session

**Constat :** docs/05 §11 demande de vérifier workers, scheduler, Reverb, PostgreSQL et Redis, et une rotation des journaux, sans dire comment. Un travail perdu par Redis laisserait un message `received` ou une réponse `pending` sans suite, et un update `failed` ne peut pas être rejoué aujourd'hui. L'envoi d'un fichier (60 s au plus) retient l'unique worker Telegram, donc la réception. Le rechargement de secours toutes les 30 secondes prolonge la session.

**Recommandation :**
1. Redis écrit ses files sur le disque et ne supprime jamais un travail par manque de mémoire.
2. Toutes les 5 minutes, le scheduler remet en file ce qui attend depuis plus de 10 minutes : updates `received`, réponses `pending`, pièces jointes `pending`. Les règles d'envoi ne changent pas : une réponse déjà tentée devient « Envoi incertain » (R10).
3. Une commande rejoue les updates `failed`, une fois leur cause corrigée.
4. En production, `queue-telegram` lance 2 processus, `queue-default` un seul ; les deux nombres se règlent par configuration. L'ordre des réponses d'un chat reste garanti par son verrou. Un job d'envoi abandonné ne met les réponses de son chat en échec que s'il prend ce verrou sans attendre, ou s'il a dépassé son propre délai. Deux messages d'un chat datés de la même seconde peuvent s'afficher dans l'ordre de traitement.
5. `php artisan sav:health` donne une ligne par composant : base, Redis, Reverb, workers, scheduler, dernière sauvegarde, disque (seuil 80 %), travaux et updates en échec. Code de sortie non nul au moindre défaut. Un worker est tenu pour arrêté après 120 s sans signe de vie, le scheduler après 180 s. Les lignes `failed_jobs` de `ProcessUpdate` ne se comptent pas en plus des updates `failed`.
6. Pas d'alerte automatique en V1, ni Horizon, ni écran de supervision : le responsable lance `sav:health` chaque semaine et en cas de doute. Une alerte poussée (e-mail, message) serait une fonction de plus, à décider ici.
7. Journaux : sortie standard des conteneurs, 5 fichiers de 10 Mo au plus par conteneur (soit 10 fichiers pour les 2 conteneurs `queue-telegram`), niveau `info`.
8. Session : 120 minutes sans activité, comme aujourd'hui. Un écran laissé ouvert peut la prolonger ; c'est accepté pour un poste de travail, et la désactivation d'un compte ferme toujours ses sessions (R30).

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q82), dans docs/05 §4, §5, §7, §9 et §11 et docs/06 (Lot 6 et §2), et suivie par la story 6.2. Aucun changement dans docs/01 à 04. Elle reste à confirmer.

### Q83 — Mise à jour et retour à la version précédente

**Constat :** docs/05 §12 donne les étapes d'une mise à jour, sans dire qui la lance, quelle version, où l'image est construite, ce qui se passe si une étape échoue, ni ce que devient la base lors d'un retour arrière.

**Recommandation :**
1. Le responsable lance une commande sur le serveur, avec une version de `main` dont la vérification automatique est verte. GitHub n'a aucun accès au serveur.
2. L'image est construite sur le serveur, sans registre d'images ; l'image précédente est conservée.
3. Ordre : sauvegarde, construction, page de maintenance, migrations, caches, redémarrage des services, contrôle `sav:health`, réouverture. Une étape en échec ou un service qui reste arrêté remet la version précédente en service ; les autres défauts de `sav:health` (ancien échec, disque) sont affichés sans annuler la mise à jour.
4. L'interruption dure quelques minutes. Telegram renvoie ensuite les messages refusés pendant ce temps.
5. Le retour arrière remet l'image précédente sans annuler les migrations : une migration reste donc lisible par la version d'avant (une colonne se supprime une version plus tard). Sinon, on restaure la sauvegarde d'avant la mise à jour, en perdant ce qui a suivi (Q81).
6. Le guide `docs/08-exploitation.md` décrit chaque opération pour une personne qui ne développe pas.

**Décision :**
À confirmer par le responsable du projet.

**Report :** la recommandation est inscrite, avec le renvoi (Q83), dans docs/05 §12 et docs/06 (Lot 6 et §2), et suivie par la story 6.4. Aucun changement dans docs/01 à 04. Elle reste à confirmer.
