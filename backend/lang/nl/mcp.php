<?php

return [
    'project_not_found' => 'Project niet gevonden. Gebruik de projectnaam, de projectcode (PRJ-0003) of het id uit list-projects; lijkt de naam op meer projecten, gebruik dan de code.',
    'task_not_found' => 'Taak niet gevonden in dit project. Haal de taak-id op met list-tasks of get-project.',
    'nothing_to_change' => 'Geef minstens één van status, progress of description mee.',
    'owner_only' => 'Alleen de eigenaar van het dashboard kan projecten aanmaken.',
    'authorize_failed' => 'Inloggen voor de koppeling lukte niet. Open het dashboard, log in en probeer het opnieuw vanuit Claude.',
    'search_needs_term' => 'Geef een zoekterm van minstens 2 tekens of een of meer tags.',
    'no_pending' => 'Er wacht geen koppelverzoek. Start het koppelen opnieuw vanuit Claude.',
    'client_not_found' => 'Deze AI-koppeling bestaat niet (meer) of is al ingetrokken.',
    'builder_token_invalid' => 'Dit bouwtoken is onbekend, ingetrokken of verlopen. Maak in het dashboard een nieuw token aan (Instellingen → Koppelingen → Bouwtokens).',
    'builder_token_not_found' => 'Dit bouwtoken bestaat niet (meer) of is al ingetrokken.',
    'builder_token_limit' => 'Deze bouwer heeft al het maximum aan actieve bouwtokens. Trek er eerst één in.',
    'builder_token_not_builder' => 'Kies een gebruiker met de rol bouwer die niet geblokkeerd is.',
    'house_missing' => 'Er is nog geen huisbestand. Kies het eerste in het dashboard (Instellingen → Koppelingen → Home Assistant).',
    'house_path' => 'Er is niets opgeslagen: ":path" staat niet in het huisbestand. Lees het deel erboven met get-house-file.',
    'house_light_off' => 'Deze server rekent geen licht uit: de container daarvoor is hier niet ingericht.',
    'house_light_base' => 'Er is niets opgeslagen: dit licht hoort bij een andere versie van de kamer dan nu in het huis staat. Plaats eerst de kamer zelf met prepare-house-room-upload.',
    'house_invalid' => 'Er is niets opgeslagen: het huisbestand zou niet meer kloppen (:reason)',
];
