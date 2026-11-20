# Revisor frontend (Municipio + Revisionary)

Must-use-plugin som ger rollen `revisor` (Revisionary) en förenklad frontend-upplevelse
på Municipio/Modularity-sajter.

## Vad den gör (bara för användare med rollen `revisor`)

- Döljer WordPress adminbar i frontend.
- Flytande knappgrupp nere till höger:
  - **Lämna förslag på ändringar** – leder till Revisionarys skapa-revision-route för aktuell sida/post.
    Finns redan en egen osänd revision går knappen direkt dit ("Fortsätt på ditt förslag").
    Visas bara för posttyper där revisioner är aktiverade.
  - **Logga ut** – med bekräftelsefråga.
- Penna i övre högra hörnet på varje Modularity-modul som hör till den aktuella sidan, med tooltip
  (modulens typ och namn) och inringad modulyta vid hover. Övriga pennor döljs medan man hovrar en.
  Pennorna läggs in på klientsidan eftersom Modularity fragment-cachar modulernas HTML.
- Gul notis i toppen av sidan när sidan har moduler som redigeras separat.
- Efter inloggning: startsidan eller sidan man kom från (aldrig wp-admin).

## Rättigheter

`edit_modules` och `edit_other_modules` ges i minnet (`user_has_cap`, inget skrivs till databasen) bara:
frontend, skapa-revision-anropet i admin, samt redigering av revisorns EGEN ej publicerade revision.
Aldrig `edit_published_*` – revisorn kan inte godkänna sina egna revisioner.

## Installation

Lägg mappen i `wp-content/mu-plugins/wpmu-revisor-frontend/`. Kräver att `mu-plugins/loader.php`
laddar plugins i undermappar, samt Revisionary och Modularity.
