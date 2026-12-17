// Données fictives de la maquette. Aujourd'hui = mercredi 17 décembre 2026 (heure d'Antananarivo).
const TODAY = '2026-12-17';

const TEAMS = {
  support: 'Support',
  logistique: 'Logistique',
  compta: 'Comptabilité',
  direction: 'Direction',
};

const ROLES = {
  admin: 'Administrateur',
  superviseur: 'Superviseur',
  agent: 'Agent relation client',
  intervenant: 'Intervenant',
  observateur: 'Observateur',
};

// Correspondance rôle → permissions (R17 + Q21/Q25 à confirmer). Une seule table, comme dans le code.
const PERMS = {
  admin: ['*'],
  superviseur: ['conv.view','conv.reply','conv.note','conv.status','ticket.view','ticket.create','ticket.edit','ticket.comment','assign.self','assign.reassign','tags.apply','tags.manage','canned.manage','client.create','charge.view'],
  agent: ['conv.view','conv.reply','conv.note','conv.status','ticket.view','ticket.create','ticket.edit','ticket.comment','assign.self','tags.apply','client.create'],
  intervenant: ['ticket.view','ticket.status','ticket.comment','assign.self'],
  observateur: ['conv.view','ticket.view'],
};

const USERS = {
  rado:     {id:'rado', name:'Rado Rakotomalala', short:'Rado R.', ini:'RR', email:'rado@lantiban.mg', role:'admin', teams:['direction'], active:true},
  mamy:     {id:'mamy', name:'Mamy Rasolo', short:'Mamy R.', ini:'MR', email:'mamy@lantiban.mg', role:'superviseur', teams:['support','direction'], active:true},
  hery:     {id:'hery', name:'Hery Randria', short:'Hery R.', ini:'HR', email:'hery@lantiban.mg', role:'agent', teams:['support','logistique'], active:true},
  fanja:    {id:'fanja', name:'Fanja Rabe', short:'Fanja R.', ini:'FR', email:'fanja@lantiban.mg', role:'agent', teams:['support','logistique'], active:true},
  soa:      {id:'soa', name:'Soa Rakoto', short:'Soa R.', ini:'SR', email:'soa@lantiban.mg', role:'agent', teams:['compta'], active:true},
  tiana:    {id:'tiana', name:'Tiana Andria', short:'Tiana A.', ini:'TA', email:'tiana@lantiban.mg', role:'intervenant', teams:['logistique'], active:true},
  toky:     {id:'toky', name:'Toky Razafy', short:'Toky R.', ini:'TR', email:'toky@lantiban.mg', role:'intervenant', teams:['logistique'], active:true},
  voahangy: {id:'voahangy', name:'Voahangy Ranaivo', short:'Voahangy R.', ini:'VR', email:'voahangy@lantiban.mg', role:'observateur', teams:['support'], active:true},
  kiady:    {id:'kiady', name:'Kiady Rasoa', short:'Kiady R.', ini:'KR', email:'kiady@lantiban.mg', role:'agent', teams:['support'], active:false},
};
const ROLE_USER = {admin:'rado', superviseur:'mamy', agent:'hery', intervenant:'tiana', observateur:'voahangy'};

const PARTICIPANTS = {
  p1: {id:'p1', tgId:'5839201174', name:'Andry Rakoto', first:'Andry', last:'Rakoto', username:'andry_rk', groups:[], client:'k1'},
  p2: {id:'p2', tgId:'6120448392', name:'Lova Rabe', first:'Lova', last:'Rabe', username:'lova_rb', groups:['c2'], client:'k2'},
  p3: {id:'p3', tgId:'7011839924', name:'Nirina', first:'Nirina', last:null, username:null, groups:['c2'], client:null},
  p4: {id:'p4', tgId:'5502938817', name:'Tsiry Rajaona', first:'Tsiry', last:'Rajaona', username:'tsiryr', groups:['c3'], client:null},
  p5: {id:'p5', tgId:'5998102233', name:'Mialy Andriamasy', first:'Mialy', last:'Andriamasy', username:null, groups:[], client:'k4'},
  p6: {id:'p6', tgId:'6403321190', name:'Naina Ravelo', first:'Naina', last:'Ravelo', username:'naina_rv', groups:[], client:null},
  p7: {id:'p7', tgId:'6877120045', name:'Haja', first:'Haja', last:null, username:'haja_bk', groups:['c6'], client:'k3'},
  p8: {id:'p8', tgId:'5120093847', name:'Jean-Marc Dupuis', first:'Jean-Marc', last:'Dupuis', username:'jmdupuis', groups:[], client:null},
};

const CLIENTS = {
  k1: {id:'k1', name:'Andry Rakoto', contacts:['+261 34 12 345 67'], identities:['p1']},
  k2: {id:'k2', name:'Rabe Distribution (Lova Rabe)', contacts:['lova@rabe-distribution.mg','+261 32 44 210 08'], identities:['p2']},
  k3: {id:'k3', name:'Boutique Analakely', contacts:['Analakely, Antananarivo','+261 33 07 118 52'], identities:['p7']},
  k4: {id:'k4', name:'Mialy Andriamasy', contacts:[], identities:['p5']},
};

const BOTS = {
  b1: {id:'b1', name:'Lantiban SAV', username:'LantibanSAV_bot', team:'support', state:'ok', tokenDate:'12 déc. 2026'},
  b2: {id:'b2', name:'Lantiban Revendeurs', username:'LantibanPro_bot', team:'logistique', state:'webhook', tokenDate:'12 déc. 2026'},
};

const CONVS = {
  c1: {id:'c1', kind:'private', name:'Andry Rakoto', participant:'p1', bot:'b1', team:'support', agent:'hery', status:'open', prio:'high', unread:2, time:'09:41', tags:['routeur','retour']},
  c2: {id:'c2', kind:'group', name:'Revendeurs Tana', topic:'Livraisons', bot:'b2', team:'logistique', agent:null, status:'open', prio:'normal', unread:5, time:'09:38', tags:['livraison'], members:['p2','p3']},
  c3: {id:'c3', kind:'group', name:'Club Clients Pro', bot:'b1', team:'compta', agent:null, status:'open', prio:'urgent', unread:1, time:'09:30', tags:['facture'], members:['p4']},
  c4: {id:'c4', kind:'private', name:'Mialy Andriamasy', participant:'p5', bot:'b1', team:'support', agent:'fanja', status:'open', prio:'low', unread:0, time:'09:15', tags:[]},
  c5: {id:'c5', kind:'private', name:'Naina Ravelo', participant:'p6', bot:'b1', team:'compta', agent:'soa', status:'open', prio:'normal', unread:0, time:'Hier', tags:['facture']},
  c6: {id:'c6', kind:'group', name:'Boutique Analakely', topic:'SAV', bot:'b1', team:'support', agent:'hery', status:'open', prio:'normal', unread:0, time:'Hier', tags:[], members:['p7']},
  c7: {id:'c7', kind:'private', name:'Jean-Marc Dupuis', participant:'p8', bot:'b1', team:'support', agent:'hery', status:'closed', prio:'normal', unread:0, time:'Lun.', tags:[]},
};

// dir : in (Telegram entrant), out (réponse envoyée), note (note interne). send : sent | pending | failed
const MSGS = {
  c1: [
    {id:'m11', dir:'in', who:'p1', at:'09:12', text:"Bonjour, j'ai commandé un routeur mardi (commande 4471) et il ne s'allume pas du tout."},
    {id:'m12', dir:'in', who:'p1', at:'09:13', att:{kind:'image', name:'photo_routeur.jpg', size:'1,2 Mo'}},
    {id:'m13', dir:'note', who:'fanja', at:'09:20', text:"Lot de routeurs reçu le 12/12 : déjà 3 retours identiques. Je vérifie avec l'entrepôt avant tout échange. @Hery R."},
    {id:'m14', dir:'out', who:'hery', at:'09:24', send:'sent', text:"Bonjour Andry, merci pour la photo. Pouvez-vous essayer avec un autre adaptateur secteur ?"},
    {id:'m15', dir:'in', who:'p1', at:'09:41', text:"Même chose avec un autre adaptateur."},
    {id:'m16', dir:'in', who:'p1', at:'09:41', att:{kind:'video', name:'essai_branchement.mp4', size:'34 Mo', tooLarge:true}},
  ],
  c2: [
    {id:'m21', dir:'in', who:'p2', at:'08:52', text:"Bonjour, le colis pour Antsirabe (bon 8812) n'est toujours pas arrivé."},
    {id:'m22', dir:'in', who:'p2', at:'08:53', text:"Le client final appelle tous les jours."},
    {id:'m23', dir:'in', who:'p3', at:'09:05', text:"Et chez nous il manque 2 cartons sur la livraison de lundi."},
    {id:'m24', dir:'out', who:'fanja', at:'09:10', send:'sent', text:"Bien noté, je vérifie avec l'entrepôt et je reviens vers vous ce matin."},
    {id:'m25', dir:'note', who:'fanja', at:'09:12', text:"SAV-000124 et SAV-000125 créés. Tiana est sur le colis d'Antsirabe."},
    {id:'m26', dir:'in', who:'p3', at:'09:31', text:"Autre chose : on n'a plus de comptes pub, il faudrait nous en livrer 5 avant vendredi."},
    {id:'m27', dir:'in', who:'p2', at:'09:38', text:"Le camion pour Antsirabe est parti ? Et pensez aux étiquettes pour la promo de Noël."},
  ],
  c3: [
    {id:'m31', dir:'in', who:'p4', at:'09:30', text:"Quelqu'un a la facture de novembre ? On est bloqués pour la clôture du mois."},
  ],
  c4: [
    {id:'m41', dir:'in', who:'p5', at:'09:02', text:"Bonjour, avez-vous lancé le remboursement de ma commande 4310 ?"},
    {id:'m42', dir:'out', who:'fanja', at:'09:15', send:'sent', text:"Bonjour Mialy, oui : le remboursement part aujourd'hui."},
  ],
  c5: [
    {id:'m51', dir:'in', who:'p6', at:'16:40', att:{kind:'file', name:'facture-1184.pdf', size:'220 Ko'}},
    {id:'m52', dir:'in', who:'p6', at:'16:41', text:"Voici la facture, le montant ne correspond pas au devis."},
  ],
  c6: [
    {id:'m61', dir:'in', who:'p7', at:'15:02', text:"Le terminal de paiement redémarre en boucle depuis ce matin."},
    {id:'m62', dir:'out', who:'hery', at:'15:20', send:'sent', text:"Le technicien passe jeudi matin."},
    {id:'m63', dir:'in', who:'p7', at:'15:31', text:"Merci. Et on n'a plus de comptes pub pour la page de la boutique, il nous en faut 5."},
  ],
  c7: [
    {id:'m71', dir:'in', who:'p8', at:'10:02', text:"Le code promo NOEL26 ne fonctionne pas."},
    {id:'m72', dir:'out', who:'hery', at:'10:15', send:'sent', text:"C'est corrigé, vous pouvez réessayer."},
    {id:'m73', dir:'in', who:'p8', at:'10:20', text:"Merci, c'est réglé."},
  ],
};

// Tickets. conv: null = créé sans conversation (Q20). createdBy = demandeur (Q25). due = échéance (Q23).
const TICKETS = {
  t120: {id:'t120', num:'SAV-000120', title:'Remboursement commande 4310', client:'k4', conv:'c4', status:'resolved', prio:'normal', team:'support', agent:'fanja', due:null, created:'10 déc.', createdBy:'fanja', msgs:['m41'], tags:[], desc:"Remboursement validé par la comptabilité.", comments:[], history:[['10 déc.','fanja','Ticket créé'],['15 déc.','fanja','Statut : Ouvert → Résolu']]},
  t121: {id:'t121', num:'SAV-000121', title:'Facture de novembre introuvable', client:null, conv:'c3', status:'new', prio:'urgent', team:'compta', agent:null, due:'2026-12-18', created:'Aujourd\u2019hui', createdBy:'soa', msgs:['m31'], tags:['facture'], desc:"Le Club Clients Pro ne retrouve pas la facture de novembre : clôture mensuelle bloquée.", comments:[], history:[['09:34','soa','Ticket créé']]},
  t122: {id:'t122', num:'SAV-000122', title:'Terminal de paiement redémarre en boucle', client:'k3', conv:'c6', status:'pending', prio:'high', team:'support', agent:'hery', due:'2026-12-18', created:'Hier', createdBy:'hery', msgs:['m61'], tags:[], desc:"Passage du technicien prévu jeudi matin.", comments:[['hery','Hier 15:22',"Technicien réservé pour jeudi 9 h."]], history:[['Hier','hery','Ticket créé'],['Hier','hery','Statut : Ouvert → En attente']]},
  t123: {id:'t123', num:'SAV-000123', title:'Inventaire des routeurs du lot du 12/12', client:null, conv:null, status:'open', prio:'high', team:'logistique', agent:'tiana', due:'2026-12-16', created:'15 déc.', createdBy:'mamy', msgs:[], tags:['routeur'], desc:"Compter les routeurs restants du lot du 12/12 et isoler ceux qui ne s'allument pas.", comments:[['tiana','16 déc. 17:05',"60 % du stock vérifié, je termine demain."]], history:[['15 déc.','mamy','Ticket créé et affecté à Tiana A.'],['16 déc.','tiana','Statut : Nouveau → Ouvert']]},
  t124: {id:'t124', num:'SAV-000124', title:'Colis Antsirabe non livré — bon 8812', client:'k2', conv:'c2', status:'open', prio:'high', team:'logistique', agent:'tiana', due:'2026-12-18', created:'Aujourd\u2019hui', createdBy:'fanja', msgs:['m21','m22','m27'], tags:['livraison'], desc:"Colis du bon 8812 attendu à Antsirabe depuis lundi.", comments:[['tiana','09:40',"Colis localisé au dépôt d'Antsirabe, livraison prévue demain matin."]], history:[['09:11','fanja','Ticket créé, affecté à Tiana A.'],['09:40','tiana','Statut : Nouveau → Ouvert'],['09:39','fanja','Message ajouté (Q18)']]},
  t125: {id:'t125', num:'SAV-000125', title:'2 cartons manquants — livraison de lundi', client:null, conv:'c2', status:'new', prio:'normal', team:'logistique', agent:null, due:'2026-12-20', created:'Aujourd\u2019hui', createdBy:'fanja', msgs:['m23'], tags:['livraison'], desc:"", comments:[], history:[['09:12','fanja','Ticket créé']]},
  t126: {id:'t126', num:'SAV-000126', title:'Livrer 5 comptes pub — Boutique Analakely', client:'k3', conv:'c6', status:'new', prio:'high', team:'direction', agent:'mamy', due:'2026-12-19', created:'Hier', createdBy:'hery', msgs:['m63'], tags:['comptes pub','suivi client'], desc:"La boutique n'a plus de comptes pub pour sa page. Livraison attendue avant vendredi.", comments:[], history:[['Hier','hery','Ticket créé et confié à Mamy R. (Direction)']]},
  t127: {id:'t127', num:'SAV-000127', title:'Étiquettes promo de Noël pour Revendeurs Tana', client:'k2', conv:'c2', status:'open', prio:'low', team:'logistique', agent:'toky', due:'2026-12-22', created:'Aujourd\u2019hui', createdBy:'fanja', msgs:['m27'], tags:[], desc:"", comments:[], history:[['09:39','fanja','Ticket créé, affecté à Toky R.']]},
  t128: {id:'t128', num:'SAV-000128', title:'Mettre à jour la grille de prix revendeurs', client:null, conv:null, status:'new', prio:'normal', team:'support', agent:null, due:'2026-12-23', created:'Aujourd\u2019hui', createdBy:'mamy', msgs:[], tags:[], desc:"Nouvelle grille au 1er janvier : mettre à jour les réponses prédéfinies et prévenir les revendeurs.", comments:[], history:[['08:30','mamy','Ticket créé']]},
  t129: {id:'t129', num:'SAV-000129', title:'Écart entre facture 1184 et devis', client:null, conv:'c5', status:'pending', prio:'normal', team:'compta', agent:'soa', due:'2026-12-15', created:'Hier', createdBy:'soa', msgs:['m51','m52'], tags:['facture'], desc:"", comments:[], history:[['Hier','soa','Ticket créé']]},
  t130: {id:'t130', num:'SAV-000130', title:'Rappeler les 3 clients du lot de routeurs', client:null, conv:null, status:'open', prio:'high', team:'support', agent:'hery', due:'2026-12-16', created:'15 déc.', createdBy:'mamy', msgs:[], tags:['routeur','suivi client'], desc:"Proposer un échange aux 3 clients touchés par le lot du 12/12.", comments:[], history:[['15 déc.','mamy','Ticket créé et affecté à Hery R.']]},
  t131: {id:'t131', num:'SAV-000131', title:'Préparer la réponse type « livraison province »', client:null, conv:null, status:'new', prio:'normal', team:'support', agent:'hery', due:'2026-12-19', created:'Hier', createdBy:'mamy', msgs:[], tags:[], desc:"", comments:[], history:[['Hier','mamy','Ticket créé et affecté à Hery R.']]},
  t132: {id:'t132', num:'SAV-000132', title:'Commande 4502 bloquée au paiement', client:null, conv:null, status:'open', prio:'urgent', team:'support', agent:'hery', due:'2026-12-17', created:'Aujourd\u2019hui', createdBy:'hery', msgs:[], tags:[], desc:"", comments:[], history:[['08:05','hery','Ticket créé']]},
  t133: {id:'t133', num:'SAV-000133', title:'Bon de retour pour Mialy', client:'k4', conv:'c4', status:'pending', prio:'normal', team:'support', agent:'fanja', due:'2026-12-20', created:'Hier', createdBy:'fanja', msgs:['m41'], tags:['retour'], desc:"", comments:[], history:[['Hier','fanja','Ticket créé']]},
  t134: {id:'t134', num:'SAV-000134', title:'Compléter la fiche client Boutique Analakely', client:'k3', conv:'c6', status:'pending', prio:'low', team:'support', agent:'hery', due:null, created:'Hier', createdBy:'hery', msgs:[], tags:[], desc:"", comments:[], history:[['Hier','hery','Ticket créé']]},
};

const CONV_HISTORY = {
  c1: [['09:23','hery','Priorité : Normale → Haute'],['09:22','fanja','Affectée à Hery R.'],['09:12',null,'Rouverte par un message entrant']],
  c2: [['08:52',null,'Nouvelle conversation, équipe par défaut du bot : Logistique']],
};

const TAGS = [
  {name:'routeur', uses:4},{name:'retour', uses:2},{name:'livraison', uses:6},{name:'facture', uses:3},{name:'comptes pub', uses:1},{name:'suivi client', uses:2},
];

const CANNED = [
  {title:'Accusé de réception', text:"Bonjour, nous avons bien reçu votre message. Un membre de l'équipe revient vers vous rapidement."},
  {title:'Demande de photo', text:"Pouvez-vous nous envoyer une photo du produit et de son étiquette (numéro de série) ?"},
  {title:'Délai de livraison', text:"Les livraisons vers les provinces prennent 2 à 4 jours ouvrés. Nous vous tenons informé dès le départ du colis."},
  {title:'Clôture', text:"Nous clôturons cette demande. N'hésitez pas à nous écrire si besoin."},
];

const NOTIFS = {
  hery: [
    {text:'Fanja R. vous a mentionné dans une note', sub:'Andry Rakoto · 09:20', go:'#/conversations/c1', unread:true},
    {text:'Conversation affectée à vous par Fanja R.', sub:'Andry Rakoto · 09:22', go:'#/conversations/c1', unread:true},
    {text:'SAV-000126 a changé de statut', sub:'Votre demande · Hier', go:'#/tickets/t126', unread:false},
  ],
  mamy: [
    {text:'Hery R. vous a confié SAV-000126', sub:'Livrer 5 comptes pub · Hier', go:'#/tickets/t126', unread:true},
    {text:'SAV-000123 est en retard', sub:'Inventaire des routeurs · échéance 16 déc.', go:'#/tickets/t123', unread:true},
  ],
  tiana: [
    {text:'Fanja R. vous a affecté SAV-000124', sub:'Colis Antsirabe · 09:11', go:'#/tickets/t124', unread:true},
    {text:'SAV-000123 est en retard', sub:'Échéance 16 déc.', go:'#/tickets/t123', unread:true},
  ],
  rado: [{text:'Le bot Lantiban Revendeurs ne reçoit plus de messages', sub:'Webhook non joignable · 08:12', go:'#/admin/bots', unread:true}],
  voahangy: [],
};
