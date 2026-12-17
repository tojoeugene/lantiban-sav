# 03 — Écrans et parcours

Ce document décrit uniquement les écrans nécessaires aux fonctionnalités du cahier des besoins.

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
- Action pour sélectionner des messages et créer un ticket.
- Tags internes.

Pour un groupe avec sujets/topics, afficher le sujet concerné et ne pas mélanger les messages de sujets différents.

## 4. Tickets

### 4.1 Liste
Afficher :
- Numéro du ticket.
- Titre.
- Client associé si connu.
- Statut.
- Priorité.
- Équipe et agent responsables.
- Date de création.

Filtres :
- Statut.
- Priorité.
- Équipe.
- Agent responsable.

### 4.2 Création
Depuis une conversation, l'utilisateur sélectionne un ou plusieurs messages, puis renseigne :
- Titre.
- Description.
- Client, si connu.
- Statut.
- Priorité.
- Équipe.
- Agent responsable, facultatif si l'équipe suffit.
- Tags, si nécessaire.

Les messages sélectionnés sont associés au ticket.

### 4.3 Détail
Afficher les informations du ticket, les messages associés, son historique, son statut, sa priorité et ses responsables.

## 5. Clients et participants

Les fiches clients et participants sont visibles par tout utilisateur connecté. Les conversations et tickets liés affichés sur ces fiches restent filtrés selon le périmètre de l'utilisateur (R17, Q04).

### 5.1 Fiche client
Afficher :
- Nom du client.
- Informations de contact disponibles et saisies dans l'application.
- Identités Telegram associées.
- Conversations et tickets liés.

Ne pas supposer qu'un participant Telegram correspond automatiquement à un client identifié.

### 5.2 Participant Telegram
Afficher :
- Identifiant Telegram numérique.
- Nom.
- Prénom et nom de famille si disponibles.
- Nom d'utilisateur si disponible.
- Groupes connus dans lesquels il est intervenu.
- Conversations associées.

## 6. Équipes et utilisateurs
L'administrateur peut :
- Créer et modifier une équipe.
- Ajouter ou retirer des membres.
- Créer, modifier et désactiver un compte.
- Attribuer un rôle.
- Générer un nouveau mot de passe pour un utilisateur. Le mot de passe généré est affiché une seule fois (Q05).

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

## 9. Réponses prédéfinies
Écran permettant aux administrateurs et superviseurs de créer, modifier et supprimer les textes réutilisables, partagés par toute l'entreprise (Q14). Dans une conversation, choisir une réponse doit remplir le champ de rédaction sans envoyer le message.

## 10. Notifications
Une zone de notifications affiche les événements internes concernant l'utilisateur. Chaque notification permet d'ouvrir l'élément associé.

## 11. Historique
Les actions importantes sont consultables depuis le ticket ou l'élément concerné, selon les droits de l'utilisateur.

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
