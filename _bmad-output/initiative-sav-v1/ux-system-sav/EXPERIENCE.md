---
name: Lantiban SAV
status: final
sources:
  - ../../../docs/01-besoins-et-acceptation.md
  - ../../../docs/02-regles-metier.md
  - ../../../docs/03-ecrans-et-parcours.md
  - ../../../docs/07-questions-ouvertes.md
updated: 2026-12-17
---

# Lantiban SAV — Contrat d'expérience

Application web interne, bureau d'abord, Vue 3 + Inertia + shadcn-vue. Interface **en français uniquement**. Visuel : [DESIGN.md](DESIGN.md). Maquette cliquable : [mockups/prototype/index.html](mockups/prototype/index.html). Ce fichier et `DESIGN.md` font foi en cas d'écart avec la maquette.

Les éléments marqués **(Q18)** à **(Q25)** viennent des décisions confirmées le 17 décembre 2026 dans [docs/07](../../../docs/07-questions-ouvertes.md), reportées dans les documents 01 à 06.

## Foundation

- Une seule application, un seul tenant (l'entreprise). Les droits viennent de R17 : chaque écran, action et chiffre est filtré côté serveur ; l'interface **masque** ce qui n'est pas permis, elle ne se contente pas de le désactiver.
- Cinq rôles : **Administrateur**, **Superviseur** (« manager »), **Agent relation client**, **Intervenant** (tickets seulement, Q21), **Observateur** (lecture seule).
- Périmètre : équipe de l'utilisateur, ou élément affecté à l'utilisateur, ou ticket créé par lui (Q25).
- Dates stockées en UTC, affichées en heure d'Antananarivo : « 09:41 », « Hier », « Lun. », puis « 12 déc. » ; date complète au survol.

## Information Architecture

| Surface | Route | Atteinte depuis | Rôles | Rôle de l'écran |
|---|---|---|---|---|
| Connexion | `/login` | Démarrage | Tous | E-mail + mot de passe (F01) |
| Tableau de bord | `/` | Navigation | Tous | 4 chiffres de F17 + « Mes tâches » |
| Conversations | `/conversations/{id?}` | Navigation, chiffres, notification | Admin, Sup., Agent, Obs. | Liste + fil + panneau de contexte |
| Tickets | `/tickets` | Navigation, chiffres | Tous | Liste filtrable, vues rapides |
| Ticket | `/tickets/{id}` | Liste, pastille de ticket, notification | Tous (périmètre) | Détail, messages liés, commentaires, historique |
| Nouveau ticket | dialogue | Liste des tickets (Q20) ou sélection de messages (F09) | Admin, Sup., Agent | Création |
| Charge de l'équipe | `/charge` | Navigation | Admin, Sup. | Charge par membre + non affectés (Q22) |
| Clients | `/clients/{id?}` | Navigation, panneau de contexte | Tous | Fiches (Q04) |
| Participant Telegram | `/participants/{id}` | Panneau de contexte, fiche client | Tous | Fiche participant |
| Notifications | popover + `/notifications` | Cloche de la navigation | Tous | Événements, lien vers l'élément |
| Tags | `/admin/tags` | Navigation › Administration | Admin, Sup. | Gestion (Q15) |
| Réponses prédéfinies | `/admin/reponses` | Navigation › Administration | Admin, Sup. | Gestion (Q14) |
| Équipes et utilisateurs | `/admin/utilisateurs` | Navigation › Administration | Admin | Comptes, rôles, équipes, mot de passe (Q05) |
| Bots Telegram | `/admin/bots` | Navigation › Administration | Admin | Bots, token, équipe par défaut (R26) |
| Accès refusé | toute route interdite | URL saisie | — | Page 403 (F10) |

**Navigation :** barre latérale fixe (`DESIGN.md` `nav`) : logo, Tableau de bord, Conversations (compteur), Tickets (compteur de mes tickets ouverts), Charge de l'équipe, Clients, Notifications (point cyan) ; groupe « Administration » ; en bas, l'utilisateur avec son menu (Thème clair/sombre/système, Se déconnecter). Une entrée non permise n'apparaît pas.

**Fenêtres :** un seul niveau de dialogue ; jamais de dialogue sur un dialogue. Les listes paginent (50 lignes), pas de défilement infini.

## Voice and Tone

Phrases courtes, vouvoiement, verbes d'action, aucune exclamation ni emoji. On nomme les choses comme les agents les disent.

| Faire | Ne pas faire |
|---|---|
| « Envoyer » / « Ajouter la note » | « Soumettre » |
| « Échec de l'envoi · Réessayer » | « Oups ! Une erreur est survenue 😕 » |
| « Aucune conversation ne correspond à ces filtres. » | « Rien à voir ici ! » |
| « Ticket SAV-000124 créé. » | « Votre ticket a été créé avec succès ! » |
| « Note interne · jamais envoyée au client » | « Note privée » (ambigu) |
| « Vous n'avez pas accès à cette page. » | « Erreur 403 Forbidden » |
| « Fichier trop volumineux pour être récupéré (limite 20 Mo). » | « Téléchargement impossible » |

Libellés fixes : statuts de conversation **Ouverte / Fermée** ; priorités **Basse / Normale / Haute / Urgente** ; statuts de ticket **Nouveau / Ouvert / En attente / Résolu / Fermé**. Ils viennent des enums PHP, jamais recopiés à la main.

## Component Patterns

| Composant | Où | Règles de comportement |
|---|---|---|
| Ligne de conversation | Liste | Clic ou `Entrée` ouvre le fil à droite sans changer de page. Ouvrir remet le compteur de non-lus à zéro (R27). Les non-lus restent en haut à date égale ; tri par dernier message. |
| Filtres de liste | Conversations, Tickets | Puces à bascule + menus Équipe / Agent. Les filtres vivent dans l'URL (partageables, conservés au retour). « Effacer les filtres » quand au moins un est actif. |
| Fil de discussion | Conversation | Ordre chronologique, séparateurs de jour. Groupes : nom de l'auteur sur chaque message ; sujet (`# Livraisons`) dans l'en-tête, jamais mélangé (R04). Défilement en bas à l'ouverture ; nouveaux messages en direct (Reverb) avec « Nouveaux messages ↓ » si l'agent est remonté. |
| Composeur | Conversation | Deux onglets : **Répondre sur Telegram** / **Note interne**. En mode note, fond jaune, bouton « Ajouter la note », placeholder qui rappelle que rien ne part. `Ctrl+Entrée` envoie. Joindre : 20 Mo max, types R29, refus immédiat avec la raison. Réponses prédéfinies : popover filtrable, le choix **remplit** le champ sans envoyer (F16). Masqué pour l'observateur. |
| État d'envoi | Message sortant | « Envoi en cours… » (horloge) → « Envoyé » (coche) → ou « Échec de l'envoi · Réessayer » en rouge (R10). Le texte n'est jamais perdu. |
| Mode sélection | Conversation | Bouton « Sélectionner des messages » ou `S` : une case apparaît sur chaque message. Barre fixe en bas : « 3 messages sélectionnés · Créer un ticket · Ajouter à un ticket existant (Q18) · Annuler ». Survol d'un message : action rapide « Créer un ticket à partir de ce message ». |
| Pastille de ticket | Sous un message lié | `SAV-000121` + statut ; plusieurs pastilles possibles (Q19). Clic → ticket. |
| Dialogue « Nouveau ticket » | Conversation, liste des tickets | Champs : Titre*, Description, Client (pré-rempli depuis l'auteur s'il est lié à un client), Statut (Nouveau), Priorité (Normale), Équipe* (toutes les équipes, Q25), Agent (filtré sur l'équipe choisie, R16), Échéance (Q23), Tags. Aperçu des messages sélectionnés en tête. Validation en ligne, bouton « Créer le ticket ». |
| Dialogue « Affecter » | Conversation, ticket, charge | Équipe puis agent (liste filtrée sur l'équipe). Bouton « M'affecter » si permis. Refus serveur expliqué sous le champ (R16). |
| Panneau de contexte | Conversation | Participant (nom, @, ID, groupes), Client lié ou « Lier à un client », **Tickets de cette conversation**, Historique, Raccourcis. Repliable (`]`). |
| Commentaires de ticket | Ticket | Fil jaune (comme les notes), composeur « Ajouter un commentaire » ; mention `@collègue` (F14) ; jamais envoyé à Telegram (Q24). |
| Tuile de chiffre | Tableau de bord | Clic → liste filtrée correspondante. |
| Table de charge | Charge de l'équipe | Une ligne par membre ; chaque nombre est un lien vers la liste filtrée ; barre de charge ; « Affecter » sur la liste des tickets non affectés. |
| Mot de passe généré | Utilisateurs | Dialogue qui affiche le mot de passe **une seule fois**, bouton « Copier », avertissement ; fermer le dialogue le fait disparaître définitivement (Q05). |
| Token de bot | Bots | Champ masqué à la saisie ; ensuite seulement « Token enregistré le {date} » et « Remplacer le token ». Jamais réaffiché (R-sécurité). « Vérifier la connexion » affiche le résultat en ligne. |
| Notifications | Cloche | Popover des 10 dernières, non lues en gras + point cyan ; « Tout marquer comme lu » ; clic → élément. |

## State Patterns

| État | Où | Traitement |
|---|---|---|
| Chargement | Listes, fil, tableau de bord | `Skeleton` shadcn-vue reprenant la forme des lignes (6 lignes, 3 bulles, 4 tuiles). Pas de spinner plein écran. |
| Liste vide (aucune donnée) | Conversations | « Aucune conversation pour l'instant. Les messages reçus par vos bots apparaîtront ici. » |
| Liste vide (filtres) | Conversations, Tickets | « Aucune conversation ne correspond à ces filtres. » + rappel des filtres + « Effacer les filtres ». |
| Rien de sélectionné | Fil | « Sélectionnez une conversation pour l'afficher. » |
| Mes tâches vides | Tableau de bord | « Aucune tâche en cours. » |
| Échec d'envoi Telegram | Message | Mention rouge sous le message + « Réessayer » ; bannière en haut du fil si plusieurs échecs. |
| Pièce jointe trop lourde | Message reçu | Carte en pointillés : nom, taille, « Fichier trop volumineux pour être récupéré (limite 20 Mo). » (R29) |
| Pièce jointe en cours | Message reçu | Carte avec « Récupération du fichier… » ; jamais bloquante. |
| Temps réel coupé | Global | Bandeau discret sous l'en-tête : « Connexion temps réel perdue. Reconnexion… » ; disparaît seul. Les actions restent possibles. |
| Erreur serveur | Toute action | Toast destructif : « L'action n'a pas abouti. Réessayez. » ; les saisies sont conservées. |
| Validation | Formulaires | Message sous le champ, en `destructive`, au moment de l'envoi puis à la correction. |
| Accès refusé | Route interdite | Page : « Vous n'avez pas accès à cette page. » + « Retour au tableau de bord ». |
| Lecture seule | Observateur | Composeur, sélection, boutons d'action absents ; bandeau « Lecture seule » dans l'en-tête du fil. |
| Compte désactivé | Session ouverte | Déconnexion immédiate, retour à la connexion avec « Votre compte a été désactivé. » (R30) |
| Trop de tentatives | Connexion | « Trop de tentatives. Réessayez dans 60 secondes. » |

## Interaction Primitives

Souris d'abord, clavier pour aller vite (pris de la direction B). Raccourcis actifs hors des champs de saisie ; `?` affiche l'aide.

- `J` / `K` — conversation ou ticket suivant / précédent
- `R` — répondre · `N` — note interne · `S` — mode sélection · `T` — créer un ticket (depuis la sélection)
- `A` — affecter · `Ctrl+Entrée` — envoyer · `Échap` — fermer le dialogue, quitter la sélection
- `]` — replier le panneau de contexte

**Interdits :** défilement infini, glisser-déposer pour affecter, actions visibles seulement au survol sans équivalent clavier, double niveau de dialogue, confirmation pour une action réversible (on confirme seulement : désactiver un compte, supprimer un tag ou une réponse, remplacer un token).

## Accessibility Floor

Pas de norme formelle exigée ; objectif : **lisible pour tout le monde, longtemps**.

- Contraste texte ≥ 4,5:1 dans les deux thèmes (vérifié dans `DESIGN.md`).
- Statut, priorité, type de message : jamais par la couleur seule (mot, forme ou icône).
- Focus visible partout (anneau `ring`), ordre de tabulation = ordre de lecture, `Échap` ferme toujours le dialogue du dessus.
- Taille de texte minimale 12 px ; zone cliquable minimale 32 px.
- Le fil de discussion annonce les nouveaux messages (`aria-live="polite"`).

## Responsive et plateformes

| Largeur | Comportement |
|---|---|
| ≥ 1440 px | Conversations en 4 colonnes (navigation, liste, fil, contexte). |
| 1280–1439 px | Panneau de contexte replié par défaut, ouvert par bouton ou `]`. |
| 1024–1279 px | Navigation réduite aux icônes (infobulles). |
| < 1024 px | Hors cible V1 : l'application reste utilisable en une colonne (liste puis fil), sans optimisation. |

## Inspiration & Anti-patterns

- **Repris de la direction A :** surfaces calmes, bulles discrètes, densité confortable.
- **Repris de la direction B :** panneau de contexte à droite, raccourcis clavier, chiffres tabulaires.
- **Rejeté :** tableau kanban des tickets (les listes filtrées suffisent en V1) ; recherche globale (hors F01–F19) ; ticket créé automatiquement à chaque message (R04) ; célébrations, confettis, emoji.

## Key Flows

### Flux 1 — Traiter un message privé (P01) · Hery, agent relation client

1. Andry écrit au bot ; la conversation remonte en tête de liste avec une pastille cyan « 2 », dans l'équipe par défaut du bot (R26).
2. Hery clique la ligne ; le fil s'ouvre, le compteur revient à zéro (R27).
3. Il tape `R`, choisit une réponse prédéfinie qui remplit le champ, l'ajuste, `Ctrl+Entrée`.
4. **Moment clé :** le message passe de « Envoi en cours… » à « Envoyé » ; l'historique garde Hery comme auteur.

Échec : Telegram refuse → « Échec de l'envoi · Réessayer » ; le texte reste, un clic relance.

### Flux 2 — Groupe actif : plusieurs demandes, plusieurs tickets (P02, P03, Q18, Q19) · Fanja, agente relation client

1. Dans « Revendeurs Tana », sujet `# Livraisons`, trois revendeurs écrivent pendant la matinée.
2. Fanja tape `S`, coche deux messages de Lova sur un colis manquant, clique « Créer un ticket ».
3. Le dialogue montre les deux messages, propose Lova comme client (déjà lié), équipe Logistique ; elle met « Haute », échéance demain, valide.
4. **Moment clé :** les deux messages portent la pastille `SAV-000124` ; le panneau de contexte liste « Tickets de cette conversation (3) ».
5. Le lendemain, Lova relance ; Fanja sélectionne la relance → « Ajouter à un ticket existant » → `SAV-000124` (Q18).

Échec : Fanja choisit un agent qui n'est pas dans l'équipe → le champ affiche « Cet agent ne fait pas partie de l'équipe Logistique. » (R16).

### Flux 3 — Ticket de suivi confié au manager (Q20, Q25) · Hery, agent relation client

1. Un client signale qu'il n'a plus de comptes pub. Depuis la conversation (ou Tickets › « Nouveau ticket » s'il n'y a pas de message), Hery crée « Livrer 5 comptes pub — Boutique Analakely ».
2. Il choisit l'équipe **Direction** et Mamy R. (superviseur), échéance vendredi.
3. **Moment clé :** Mamy reçoit une notification ; Hery retrouve le ticket dans « Mes demandes » et voit chaque changement de statut.

### Flux 4 — Mission d'un intervenant (Q21, Q24) · Tiana, intervenante entrepôt

1. Tiana se connecte : pas d'entrée Conversations dans sa navigation ; son tableau de bord affiche « Mes tâches : 4 », dont 1 en retard.
2. Elle ouvre `SAV-000124` : description, les deux messages liés (lecture seule), échéance.
3. Elle passe le statut à « En attente », commente « Colis retrouvé, départ 14 h », puis « Résolu » à la livraison.
4. **Moment clé :** Fanja (demandeuse) et l'équipe voient le commentaire et le nouveau statut ; Fanja peut répondre au client.

Échec : Tiana saisit l'URL d'une conversation → page « Vous n'avez pas accès à cette page. »

### Flux 5 — Répartir la charge (P04, Q22) · Mamy, superviseur

1. Mamy ouvre « Charge de l'équipe » › Support : Hery a 9 tickets dont 3 urgents, Fanja 3.
2. Dans « Tickets non affectés (4) », elle clique « Affecter » sur `SAV-000126` → Fanja.
3. **Moment clé :** la barre de Fanja grandit, Fanja est notifiée ; l'affectation est historisée (F18).

Échec : Mamy tente d'affecter hors de ses équipes → l'équipe n'apparaît pas dans la liste.
