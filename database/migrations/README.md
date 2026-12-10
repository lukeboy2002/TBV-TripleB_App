# Geen migraties in de app

De app deelt de database `tbv_tripleb` met de website. **De website is eigenaar van alle tabellen**:
een tabel of kolom wijzigen doe je met een migratie in de repo van de site, en die draai je vanuit de site.

`php artisan migrate` in de app vindt hier daarom niets en verandert niets.

De tests van de app draaien op een lege sqlite-database in het geheugen. De tabellen daarvoor komen uit
`tests/database/migrations`: kopieën van de migraties van de site (zelfde bestandsnaam), alleen de
tabellen die de app gebruikt. Komt er op de site een migratie bij die de app nodig heeft, kopieer die dan daarheen.
