<?php

declare(strict_types=1);

/*
 * De e-mails in het Nederlands (met "u"). Sleutels: de Franse teksten van de mailers, precies
 * zoals in de code (tests/Unit/I18n/EmailCatalogueTest.php controleert beide kanten en de
 * %placeholders%).
 */
return [
    // Layout (MailComposer, templates/emails/layout.html.twig)
    'Propriétaires' => 'Eigenaren',
    'Locations entre particuliers · CHM Montalivet et Euronat' => 'Vakantieverhuur tussen particulieren · CHM Montalivet en Euronat',
    'Cap Monta — sans commission, sans paiement en ligne.' => 'Cap Monta — geen commissie, geen online betaling.',
    'Le site vit des dons de ses utilisateurs : %link%.' => 'De site bestaat dankzij giften van zijn gebruikers: %link%.',
    'le soutenir' => 'steun de site',
    "Vous recevez ce message à la suite d'une action sur le site." => 'U ontvangt dit bericht naar aanleiding van een actie op de site.',
    'Confirmer mon adresse' => 'Mijn adres bevestigen',
    'Choisir un nouveau mot de passe' => 'Nieuw wachtwoord kiezen',
    'Me connecter' => 'Inloggen',
    'Créer un compte' => 'Account aanmaken',
    'Mettre à jour mon calendrier' => 'Mijn kalender bijwerken',
    'Ajouter mes tarifs' => 'Mijn tarieven toevoegen',
    'Voir mes demandes' => 'Mijn aanvragen bekijken',
    'Rien n’a changé' => 'Er is niets veranderd',
    'Arrêter ce rappel' => 'Deze herinnering stoppen',
    'Ouvrir mon espace' => 'Mijn account openen',
    'Lire les conditions générales' => 'De algemene voorwaarden lezen',
    'Suivre ma demande' => 'Mijn aanvraag volgen',
    'Voir les logements' => 'Accommodaties bekijken',
    'Soutenir Cap Monta' => 'Cap Monta steunen',
    'Ouvrir le lien' => 'Link openen',
    'Activer mon alerte' => 'Mijn melding activeren',
    'Arrêter mon alerte' => 'Mijn melding stoppen',

    // Algemeen
    'Bonjour,' => 'Goedendag,',
    'Bonjour %name%,' => 'Beste %name%,',
    'Son message :' => 'Bericht:',
    'Séjour : du %from% au %to% (%nights%)' => 'Verblijf: van %from% tot %to% (%nights%)',
    'Voyageurs : %travellers%' => 'Gasten: %travellers%',
    'Prix : %price%' => 'Prijs: %price%',
    'à convenir' => 'in overleg',
    '%count% adulte' => '%count% volwassene',
    '%count% adultes' => '%count% volwassenen',
    '%count% enfant' => '%count% kind',
    '%count% enfants' => '%count% kinderen',
    '%count% bébé' => '%count% baby',
    '%count% bébés' => "%count% baby's",
    '%count% animal' => '%count% huisdier',
    '%count% animaux' => '%count% huisdieren',
    '%count% nuit' => '%count% nacht',
    '%count% nuits' => '%count% nachten',
    "D'autres logements sont peut-être libres à ces dates :" => 'Andere accommodaties zijn op deze data misschien nog vrij:',

    // Aanvraag ontvangen
    'Nouvelle demande pour votre %title%' => 'Nieuwe aanvraag voor uw %title%',
    'Vous avez reçu une demande de réservation pour votre %title%.' => 'U hebt een reserveringsaanvraag ontvangen voor uw %title%.',
    "Répondez avant le %until% : passé ce délai, la demande expire\net le voyageur en est prévenu." => 'Antwoord vóór %until%: daarna vervalt de aanvraag en wordt de gast op de hoogte gebracht.',
    'Les coordonnées du voyageur vous seront transmises si vous acceptez.' => 'Als u de aanvraag accepteert, ontvangt u de contactgegevens van de gast.',
    'Votre demande est envoyée — %title%' => 'Uw aanvraag voor een %title% is verzonden',
    'Votre demande a bien été transmise au propriétaire.' => 'Uw aanvraag is doorgestuurd naar de eigenaar.',
    "Il a jusqu'au %until% pour vous répondre. Vous recevrez sa réponse\npar email. Aucun paiement n'a été demandé." => 'De eigenaar heeft tot %until% om te antwoorden. U ontvangt het antwoord per e-mail. Er is geen betaling gevraagd.',
    'Suivre ou annuler votre demande :' => 'Uw aanvraag volgen of annuleren:',

    // Herinnering
    'Rappel : une demande attend votre réponse' => 'Herinnering: een aanvraag wacht op uw antwoord',
    'Une demande pour votre %title% attend toujours votre réponse.' => 'Een aanvraag voor uw %title% wacht nog steeds op uw antwoord.',
    "Sans réponse avant le %until%, elle expirera et le voyageur ira voir\nailleurs. Accepter ou refuser prend un clic :" => 'Zonder antwoord vóór %until% vervalt de aanvraag en zoekt de gast verder. Accepteren of weigeren kost maar één klik:',
    'Dernier rappel : une demande va expirer' => 'Laatste herinnering: een aanvraag vervalt bijna',
    'Dernière heure : une demande va expirer' => 'Laatste uur: een aanvraag vervalt bijna',
    "La demande pour votre %title% expire le %until%.\nSans réponse de votre part, le voyageur ira voir ailleurs." => 'De aanvraag voor uw %title% vervalt op %until%. Zonder antwoord zoekt de gast verder.',
    'Accepter ou refuser prend un clic :' => 'Accepteren of weigeren kost maar één klik:',

    // Geaccepteerd
    'Votre séjour est accepté — %title%' => 'Uw verblijf is geaccepteerd — %title%',
    'Bonne nouvelle : le propriétaire accepte votre demande.' => 'Goed nieuws: de eigenaar heeft uw aanvraag geaccepteerd.',
    "Pour convenir de l'arrivée et du règlement, contactez-le directement :" => 'Neem rechtstreeks contact op met de eigenaar om de aankomst en de betaling af te spreken:',
    'Suivre ou annuler votre réservation :' => 'Uw reservering volgen of annuleren:',
    'Réservation confirmée — %title%' => 'Reservering bevestigd — %title%',
    'Vous avez accepté cette demande. Les dates sont bloquées dans votre calendrier.' => 'U hebt deze aanvraag geaccepteerd. De data zijn geblokkeerd in uw kalender.',
    'Coordonnées du voyageur :' => 'Contactgegevens van de gast:',
    'Cette réservation ne vous a coûté aucune commission. Cap Monta reste gratuit grâce aux dons : si le site vous rend service, vous pouvez le soutenir.' => 'Deze reservering heeft u geen commissie gekost. Cap Monta blijft gratis dankzij giften: als de site u van dienst is, kunt u hem steunen.',

    // Geweigerd, verlopen, geannuleerd
    'Votre demande — %title%' => 'Uw aanvraag voor een %title%',
    'Le propriétaire ne peut pas accueillir votre séjour du %from% au %to%.' => 'Helaas kan de eigenaar u niet ontvangen van %from% tot %to%.',
    'Pas de réponse à votre demande — %title%' => 'Geen antwoord op uw aanvraag — %title%',
    "Le propriétaire n'a pas répondu à temps à votre demande du %from% au %to%.\nElle est annulée : vous ne devez rien." => 'De eigenaar heeft niet op tijd gereageerd op uw aanvraag van %from% tot %to%. De aanvraag is geannuleerd: u bent niets verschuldigd.',
    'Demande expirée — %title%' => 'Aanvraag verlopen — %title%',
    "La demande du %from% au %to% pour votre %title% a expiré sans réponse.\nLe voyageur en a été prévenu." => 'De aanvraag van %from% tot %to% voor uw %title% is zonder antwoord verlopen. De gast is op de hoogte gebracht.',
    "Pour ne pas recevoir de demandes que vous ne pouvez pas honorer,\ngardez votre calendrier à jour :" => 'Houd uw kalender actueel, zodat u geen aanvragen ontvangt die u niet kunt aannemen:',
    'Réservation annulée — %title%' => 'Reservering geannuleerd — %title%',
    'Le propriétaire a annulé votre séjour du %from% au %to%.' => 'De eigenaar heeft uw verblijf van %from% tot %to% geannuleerd.',
    'Demande retirée — %title%' => 'Aanvraag ingetrokken — %title%',
    'Le voyageur du %from% au %to% a annulé sa réservation. Les dates sont de nouveau libres dans votre calendrier.' => 'De gast van %from% tot %to% heeft de reservering geannuleerd. De data zijn weer vrij in uw kalender.',
    'Le voyageur du %from% au %to% a retiré sa demande.' => 'De gast van %from% tot %to% heeft de aanvraag ingetrokken.',

    // Mijn aanvragen terugvinden
    'Vos demandes de réservation' => 'Uw reserveringsaanvragen',
    "Voici vos demandes de réservation en cours. Chaque lien permet de suivre la\ndemande et, si besoin, de l'annuler." => 'Hier zijn uw lopende reserveringsaanvragen. Met elke link kunt u de aanvraag volgen en zo nodig annuleren.',
    '%title% — du %from% au %to% (acceptée)' => '%title% — van %from% tot %to% (geaccepteerd)',
    '%title% — du %from% au %to% (en attente de réponse)' => '%title% — van %from% tot %to% (wacht op antwoord)',
    'Ces liens sont personnels : ne les transférez pas.' => 'Deze links zijn persoonlijk: stuur ze niet door.',

    // Account
    'Confirmez votre adresse — Cap Monta' => 'Bevestig uw e-mailadres — Cap Monta',
    'Confirmez votre adresse pour pouvoir publier votre annonce :' => 'Bevestig uw e-mailadres om uw advertentie te kunnen publiceren:',
    "Ce lien est valable 24 heures.\nSi vous n'êtes pas à l'origine de cette inscription, ignorez ce message." => "Deze link is 24 uur geldig.\nHebt u zich niet zelf ingeschreven, negeer dan dit bericht.",
    'Votre compte Cap Monta' => 'Uw Cap Monta-account',
    "Une inscription vient d'être tentée avec cette adresse, mais vous avez\ndéjà un compte Cap Monta. Connectez-vous ici :" => 'Er is zojuist geprobeerd een account aan te maken met dit adres, maar u hebt al een Cap Monta-account. Log hier in:',
    "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message :\nvotre compte n'a pas été modifié." => 'Hebt u dit niet zelf aangevraagd, negeer dan dit bericht: uw account is niet gewijzigd.',
    'Réinitialiser votre mot de passe — Cap Monta' => 'Uw wachtwoord opnieuw instellen — Cap Monta',
    'Vous avez demandé à changer votre mot de passe. Choisissez-en un nouveau ici :' => 'U hebt gevraagd uw wachtwoord te wijzigen. Kies hier een nieuw wachtwoord:',
    "Ce lien est valable une heure et ne fonctionne qu'une fois.\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message :\nvotre mot de passe actuel reste valable." => "Deze link is een uur geldig en werkt maar één keer.\nHebt u dit niet zelf aangevraagd, negeer dan dit bericht: uw huidige wachtwoord blijft geldig.",

    // Moderatie (aan de eigenaar)
    'Votre annonce a été retirée du site — Cap Monta' => 'Uw advertentie is van de site gehaald — Cap Monta',
    "Votre annonce %title% a été retirée du site à la suite d'un\nsignalement." => 'Uw advertentie %title% is na een melding van de site gehaald.',
    'Motif : %reason%' => 'Reden: %reason%',
    "Elle n'est pas supprimée : corrigez-la dans votre espace, puis répondez à ce message\npour qu'elle soit remise en ligne. Répondez aussi s'il s'agit d'une erreur." => 'De advertentie is niet verwijderd: pas deze aan in uw account en beantwoord daarna dit bericht, zodat de advertentie weer online komt. Antwoord ook als het om een vergissing gaat.',

    // Melding « Prévenez-moi » (aan de gast)
    'Activez votre alerte' => 'Activeer uw melding',
    'Vous avez demandé à être prévenu si un logement se libère :' => 'U hebt gevraagd om bericht als er een accommodatie vrijkomt:',
    'Pour activer l\'alerte, ouvrez ce lien :' => 'Open deze link om de melding te activeren:',
    "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message :\nsans activation, l'alerte et votre adresse sont effacées sous deux jours." => 'Hebt u dit niet zelf aangevraagd? Negeer dan dit bericht: zonder activering worden de melding en uw adres binnen twee dagen gewist.',
    'Un logement est libre à vos dates' => 'Er is een accommodatie vrij op uw data',
    'Un logement vient de se libérer à vos dates.' => 'Er is net een accommodatie vrijgekomen op uw data.',
    '%count% logements viennent de se libérer à vos dates.' => 'Er zijn net %count% accommodaties vrijgekomen op uw data.',
    "Les dates libres partent vite en saison : la demande de réservation\nest gratuite et le propriétaire répond sous 72 heures." => 'In het seizoen zijn vrije data snel weg: een reserveringsaanvraag is gratis en de eigenaar antwoordt binnen 72 uur.',
    'Vous ne voulez plus de ces messages ? Arrêtez l\'alerte ici :' => 'Wilt u deze berichten niet meer ontvangen? Stop de melding hier:',
    '%count% personne' => '%count% persoon',
    '%count% personnes' => '%count% personen',
    'Domaine : %resort%' => 'Domein: %resort%',

    // Algemene voorwaarden (aan de eigenaar)
    'Nos conditions générales changent — Cap Monta' => 'Onze algemene voorwaarden veranderen — Cap Monta',
    'Les conditions générales de Cap Monta ont changé.' => 'De algemene voorwaarden van Cap Monta zijn gewijzigd.',
    "Avec votre accord, et seulement avec lui, Cap Monta pourra montrer vos photos\nd'annonce sur ses comptes Instagram, Facebook, TikTok et YouTube, pour promouvoir\nvotre logement. Sans votre accord, vos photos restent sur le site, comme aujourd'hui." => 'Met uw toestemming, en alleen dan, kan Cap Monta de foto\'s van uw advertentie tonen op zijn accounts op Instagram, Facebook, TikTok en YouTube, om uw accommodatie te promoten. Zonder uw toestemming blijven uw foto\'s op de site, zoals nu.',
    "Ouvrez votre espace pour accepter les nouvelles conditions et faire votre choix\npour les photos. Vos annonces en ligne le restent dans tous les cas ; il faudra\navoir accepté pour en publier une nouvelle." => 'Open uw account om de nieuwe voorwaarden te accepteren en uw keuze voor de foto\'s te maken. Uw gepubliceerde advertenties blijven hoe dan ook online; om een nieuwe te publiceren moet u de voorwaarden hebben geaccepteerd.',
    'Vous pouvez changer d’avis à tout moment dans « Mon profil ».' => 'U kunt uw keuze op elk moment wijzigen onder “Mijn profiel”.',

    // Maandelijkse kalenderherinnering (aan de eigenaar)
    "Ces annonces n'affichent plus le badge « Calendrier à jour » : leur calendrier\nn'a pas été vérifié depuis plus de 30 jours." => 'Deze advertenties tonen het label “Kalender actueel” niet meer: de kalenders zijn al meer dan 30 dagen niet gecontroleerd.',
    "Votre annonce n'affiche plus le badge « Calendrier à jour » : son calendrier\nn'a pas été vérifié depuis plus de 30 jours." => 'Uw advertentie toont het label “Kalender actueel” niet meer: de kalender is al meer dan 30 dagen niet gecontroleerd.',
    'Votre calendrier est-il à jour ?' => 'Is uw kalender up-to-date?',
    'Ajoutez vos tarifs' => 'Voeg uw tarieven toe',
    'Votre calendrier et vos tarifs' => 'Uw kalender en uw tarieven',
    "Ces annonces sont en ligne sans aucun tarif à venir : les vacanciers ne peuvent\nni les comparer, ni connaître le prix de leur séjour." => 'Deze advertenties staan online zonder komend tarief: vakantiegangers kunnen ze niet vergelijken en zien niet wat hun verblijf kost.',
    "Votre annonce est en ligne sans aucun tarif à venir : les vacanciers ne peuvent\nni la comparer, ni connaître le prix de leur séjour." => 'Uw advertentie staat online zonder komend tarief: vakantiegangers kunnen haar niet vergelijken en zien niet wat hun verblijf kost.',
    'Une période et un prix, à la semaine ou à la nuit, suffisent pour commencer :' => 'Eén periode en één prijs, per week of per nacht, zijn genoeg om te beginnen:',
    'Rien n\'a changé ? Confirmez-le en un clic, sans vous connecter :' => 'Is er niets veranderd? Bevestig het met één klik, zonder in te loggen:',
    'Des dates ont été louées ou libérées ? Mettez votre calendrier à jour :' => 'Zijn er data verhuurd of vrijgekomen? Werk uw kalender bij:',
    'Vous ne voulez plus de ce rappel mensuel ? Arrêtez-le ici :' => 'Wilt u deze maandelijkse herinnering niet meer? Stop die hier:',

    // Uitnodiging (aan de eigenaar)
    'Votre annonce est mise en avant' => 'Uw advertentie staat in de kijker',
    'Un propriétaire que vous avez invité vient de publier son annonce. Merci !' => 'Een eigenaar die u hebt uitgenodigd, heeft zojuist een advertentie gepubliceerd. Bedankt!',
    'Votre première annonce est en ligne, et vous êtes venu sur invitation. Bienvenue !' => 'Uw eerste advertentie staat online, en u kwam op uitnodiging. Welkom!',
    "Votre annonce est mise en avant sur la page d'accueil jusqu'au %until%.\nElle porte la mention « Mis en avant », et il n'y a rien à payer." => 'Uw advertentie staat tot %until% in de kijker op de startpagina. Ze draagt het label “In de kijker” en u hoeft niets te betalen.',
    'Vous connaissez un autre propriétaire ? Votre lien d’invitation est dans votre espace :' => 'Kent u nog een eigenaar? Uw uitnodigingslink staat in uw account:',
];
