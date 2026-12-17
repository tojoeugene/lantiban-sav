---
name: Lantiban SAV
description: Helpdesk Telegram interne de Lantiban. shadcn-vue sur Laravel + Inertia + Tailwind ; ce DESIGN.md ne décrit que la couche de marque posée sur les défauts shadcn-vue.
status: final
updated: 2026-12-17
colors:
  # Mode clair (défaut). Noms alignés sur les variables CSS de shadcn-vue.
  background: '#F5F5F2'
  foreground: '#1A1D21'
  card: '#FFFFFF'
  card-foreground: '#1A1D21'
  popover: '#FFFFFF'
  popover-foreground: '#1A1D21'
  muted: '#F0F0EC'
  muted-foreground: '#5B6470'
  accent: '#F0F0EC'            # survol shadcn (PAS le cyan de marque)
  accent-foreground: '#1A1D21'
  border: '#E2E3DF'
  input: '#E2E3DF'
  ring: '#2F6CA3'
  primary: '#2F6CA3'           # bleu acier du logo, assombri pour le contraste
  primary-foreground: '#FFFFFF'
  primary-soft: '#EEF3F9'      # ligne sélectionnée, onglet actif
  destructive: '#B42318'
  destructive-soft: '#FDECEA'
  success: '#1E7A46'
  success-soft: '#E7F4EC'
  warning: '#8A5A00'
  warning-soft: '#FDF3DC'
  signal: '#5CE0E6'            # cyan du logo : repère « non lu », jamais du texte sur fond clair
  signal-foreground: '#062A2D'
  bubble-in: '#FFFFFF'
  bubble-in-border: '#E2E3DF'
  bubble-out: '#E8F1FA'
  bubble-out-border: '#D3E3F3'
  note: '#FFF6DB'
  note-foreground: '#6B4E00'
  note-border: '#F0D78A'
  # Mode sombre (réglage utilisateur)
  background-dark: '#16191D'
  foreground-dark: '#E6E8EB'
  card-dark: '#1E2227'
  card-foreground-dark: '#E6E8EB'
  popover-dark: '#23282E'
  popover-foreground-dark: '#E6E8EB'
  muted-dark: '#262C33'
  muted-foreground-dark: '#9AA3AE'
  accent-dark: '#262C33'
  accent-foreground-dark: '#E6E8EB'
  border-dark: '#2E343B'
  input-dark: '#2E343B'
  ring-dark: '#7FB3E0'
  primary-dark: '#7FB3E0'
  primary-foreground-dark: '#0B1A28'
  primary-soft-dark: '#1D3247'
  destructive-dark: '#F2B8B5'
  destructive-soft-dark: '#3B1E1C'
  success-dark: '#8FD4A8'
  success-soft-dark: '#17301F'
  warning-dark: '#E9C46A'
  warning-soft-dark: '#33290F'
  signal-dark: '#5CE0E6'
  signal-foreground-dark: '#062A2D'
  bubble-in-dark: '#23282E'
  bubble-in-border-dark: '#2E343B'
  bubble-out-dark: '#1D3247'
  bubble-out-border-dark: '#28425C'
  note-dark: '#3A2F12'
  note-foreground-dark: '#F1D58A'
  note-border-dark: '#5A4716'
typography:
  # Pile système : aucune police à télécharger, rendu natif net (Segoe UI sous Windows).
  body:
    fontFamily: 'system-ui, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif'
    fontSize: 14px
    fontWeight: '400'
    lineHeight: '1.45'
  body-sm:
    fontFamily: '{typography.body.fontFamily}'
    fontSize: 12.5px
    fontWeight: '400'
    lineHeight: '1.4'
  label:
    fontFamily: '{typography.body.fontFamily}'
    fontSize: 13px
    fontWeight: '600'
    lineHeight: '1.3'
  overline:
    fontFamily: '{typography.body.fontFamily}'
    fontSize: 11px
    fontWeight: '600'
    lineHeight: '1.2'
    letterSpacing: 0.06em
  title:
    fontFamily: '{typography.body.fontFamily}'
    fontSize: 18px
    fontWeight: '600'
    lineHeight: '1.25'
  title-lg:
    fontFamily: '{typography.body.fontFamily}'
    fontSize: 22px
    fontWeight: '600'
    lineHeight: '1.2'
    letterSpacing: -0.01em
  metric:
    fontFamily: '{typography.body.fontFamily}'
    fontSize: 28px
    fontWeight: '600'
    lineHeight: '1.1'
  mono:
    fontFamily: 'ui-monospace, "Cascadia Mono", Consolas, monospace'
    fontSize: 12px
    fontWeight: '400'
    lineHeight: '1.4'
rounded:
  sm: 4px
  md: 6px
  lg: 8px
  xl: 12px
  full: 9999px
spacing:
  # Échelle Tailwind héritée (pas de 4 px). Jetons nommés seulement :
  nav-width: 232px
  list-width: 360px
  context-width: 288px
  row-y: 12px
  page-x: 24px
components:
  button-primary:
    background: '{colors.primary}'
    foreground: '{colors.primary-foreground}'
    radius: '{rounded.lg}'
  unread-badge:
    background: '{colors.signal}'
    foreground: '{colors.signal-foreground}'
    radius: '{rounded.full}'
    typography: '{typography.label}'
  list-row-selected:
    background: '{colors.primary-soft}'
    indicator: '{colors.primary}'
  message-incoming:
    background: '{colors.bubble-in}'
    border: '{colors.bubble-in-border}'
    radius: '{rounded.xl}'
  message-outgoing:
    background: '{colors.bubble-out}'
    border: '{colors.bubble-out-border}'
    radius: '{rounded.xl}'
  internal-note:
    background: '{colors.note}'
    foreground: '{colors.note-foreground}'
    border: '{colors.note-border}'
    radius: '{rounded.lg}'
  ticket-chip:
    background: '{colors.card}'
    foreground: '{colors.primary}'
    border: '{colors.border}'
    radius: '{rounded.sm}'
    typography: '{typography.mono}'
  status-pill:
    background: '{colors.muted}'
    border: '{colors.border}'
    radius: '{rounded.full}'
    typography: '{typography.body-sm}'
  metric-tile:
    background: '{colors.card}'
    border: '{colors.border}'
    radius: '{rounded.lg}'
    typography: '{typography.metric}'
  context-panel:
    background: '{colors.card}'
    border: '{colors.border}'
    width: '{spacing.context-width}'
  nav:
    background: '{colors.card}'
    active: '{colors.primary-soft}'
    width: '{spacing.nav-width}'
---

## Brand & Style

Un outil de travail, utilisé huit heures par jour par des agents de relation client, des intervenants et des managers. Le style est **calme, net et dense juste ce qu'il faut** (direction « A · Posé », enrichie du panneau de contexte et des raccourcis de « B · Opérations »). La marque Lantiban apparaît par touches : le mégaphone dans la navigation, le bleu acier pour l'action, le cyan comme repère de ce qui est nouveau.

Posture de système : **delta sur shadcn-vue** (starter kit Laravel Vue). Tous les composants shadcn-vue gardent leur comportement ; ce fichier ne fixe que les couleurs, la typographie, les rayons et quelques composants métier. `DESIGN.md` et `EXPERIENCE.md` font foi en cas d'écart avec une maquette.

## Colors

- **Bleu acier `{colors.primary}`** — dérivé du `#4681B4` du logo, assombri pour atteindre 5,5:1 sur blanc. Boutons principaux, liens, ligne sélectionnée, focus. Rien d'autre.
- **Cyan signal `{colors.signal}`** — le cyan du logo. Uniquement pour la pastille de non-lus et le point de notification, toujours avec `{colors.signal-foreground}` dessus (9,6:1). **Jamais** en texte ou en bouton sur fond clair (1,6:1 : illisible).
- **Neutres chauds** — fond `{colors.background}` légèrement chaud pour réduire l'éblouissement sur de longues sessions ; cartes blanches ; texte secondaire `{colors.muted-foreground}` à 6:1.
- **Jaune note `{colors.note}`** — réservé aux notes internes et aux commentaires internes de ticket. Une couleur qui veut dire « ceci ne part jamais chez le client ».
- **États** — `{colors.destructive}` (urgent, échec d'envoi, en retard), `{colors.warning}` (priorité haute, non affecté, en attente), `{colors.success}` (ouverte, résolu, envoyé). Toujours doublés d'un mot ou d'une forme.
- **Mode sombre** — chaque jeton a sa variante `*-dark`, activée par la classe `dark` de shadcn-vue. Tous les couples texte/fond vérifiés ≥ 4,5:1 dans les deux modes.

À éviter : dégradés, violet, couleurs vives décoratives, plus de deux couleurs de marque à l'écran.

## Typography

Pile système (`{typography.body.fontFamily}`) : aucune police web, rendu natif, chiffres tabulaires activés partout où l'on compare des nombres (`font-variant-numeric: tabular-nums`). Corps `{typography.body}` à 14 px ; métadonnées `{typography.body-sm}` ; titres d'écran `{typography.title}` ; chiffres du tableau de bord `{typography.metric}`. Identifiants techniques (ID Telegram, numéros de ticket dans les pastilles) en `{typography.mono}`.

## Layout & Spacing

Bureau d'abord. Échelle Tailwind héritée. Boîte de conversations en quatre colonnes : navigation `{spacing.nav-width}`, liste `{spacing.list-width}`, fil de discussion (fluide), panneau de contexte `{spacing.context-width}`. Les autres écrans : navigation + contenu avec marge `{spacing.page-x}`. Points de rupture dans `EXPERIENCE.md#responsive-et-plateformes`.

## Elevation & Depth

Pas d'ombres de décoration. La hiérarchie vient des surfaces (fond chaud → carte blanche) et des bordures `{colors.border}`. Seuls les menus, popovers et boîtes de dialogue portent l'ombre par défaut de shadcn-vue.

## Shapes

`{rounded.lg}` (8 px) pour boutons, champs et cartes ; `{rounded.xl}` (12 px) pour les bulles de message ; `{rounded.sm}` pour pastilles de ticket et tags ; `{rounded.full}` réservé aux pastilles de statut et au compteur de non-lus.

## Components

Repris tels quels de shadcn-vue : `Button`, `Input`, `Textarea`, `Select`, `Combobox`, `Dialog`, `DropdownMenu`, `Popover`, `Tabs`, `Table`, `Checkbox`, `Badge`, `Avatar`, `Tooltip`, `Sonner` (toasts), `Skeleton`, `Separator`, `Calendar` (échéance).

Composants métier :

- **Pastille de non-lus** — `{components.unread-badge}`. Chiffre seul, masquée à zéro.
- **Ligne de liste** — avatar à initiales, nom en gras, type (Privé/Groupe) en étiquette bordée, dernier message en `{colors.muted-foreground}` (en `{colors.foreground}` si non lu), ligne de méta : priorité · équipe · agent. Sélection : `{components.list-row-selected}` + filet gauche de 3 px.
- **Message entrant / sortant** — `{components.message-incoming}` à gauche, `{components.message-outgoing}` à droite, coin supérieur côté auteur réduit à 4 px. En-tête : auteur, heure, état d'envoi.
- **Note interne** — `{components.internal-note}`, centrée, 80 % de largeur, icône cadenas + « Note interne · jamais envoyée au client ».
- **Pastille de ticket** — `{components.ticket-chip}` sous un message lié (`SAV-000121`), cliquable.
- **Pastille de statut** — `{components.status-pill}` avec point coloré + libellé.
- **Indicateur de priorité** — urgente : triangle plein `{colors.destructive}` ; haute : carré plein `{colors.warning}` ; normale : texte seul ; basse : carré vide `{colors.muted-foreground}`.
- **Tuile de chiffre** — `{components.metric-tile}`, cliquable vers la liste filtrée.
- **Barre de charge** — barre horizontale segmentée (nouveaux / ouverts / en attente) dans l'écran Charge de l'équipe ; segments en `{colors.primary}`, `{colors.primary-soft}` bordé, `{colors.warning-soft}`.
- **Panneau de contexte** — `{components.context-panel}` : sections en `{typography.overline}`.

## Do's and Don'ts

| Faire | Ne pas faire |
|---|---|
| Garder les défauts shadcn-vue hors des jetons listés ici | Créer de nouveaux styles de bouton ou de carte |
| Cyan uniquement pour « nouveau / non lu » | Cyan en texte, en bouton ou en fond de bannière en mode clair |
| Doubler chaque couleur d'état d'un mot ou d'une forme | Coder la priorité ou le statut par la seule couleur |
| Icônes Lucide (incluses avec shadcn-vue), trait 1,75 | Emoji comme icône, illustrations décoratives |
| Jaune réservé aux notes et commentaires internes | Jaune pour un avertissement générique |
| Contenu réel et concis | Dégradés, verre dépoli, ombres décoratives, animations d'ambiance |
