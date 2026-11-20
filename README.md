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

## Filter

Alla filter har prefixet `revisionary_modularity_`.

| Filter | Argument | Beskrivning |
|---|---|---|
| `revisionary_modularity_hidden_metaboxes` | `string[] $ids` | Element-ID:n för metaboxar som döljs för revisorer i wp-admin (t.ex. `acf-group_64227d79a7f57`, `modularity-usage`). Ogiltiga ID-tecken filtreras bort. |
| `revisionary_modularity_show_module_pencil` | `bool $show, WP_Post $module, array $target, int $postId` | Returnera `false` för att inte visa pennan på en modul (t.ex. `mod-spacer`). `$target` är `['url' => string, 'existing' => bool]`. |
| `revisionary_modularity_show_suggest_button` | `bool $show, WP_Post $post, array $target` | Returnera `false` för att dölja knappen "Lämna förslag på ändringar" för en post. |
| `revisionary_modularity_login_redirect` | `string $url, WP_User $user, string $requestedRedirectTo` | Vart revisorn skickas efter inloggning (standard: startsidan eller sidan man kom från). |

### Exempel

```php
// Dölj pennan på mellanrum och script.
add_filter('revisionary_modularity_show_module_pencil', function ($show, $module) {
    return in_array($module->post_type, ['mod-spacer', 'mod-script'], true) ? false : $show;
}, 10, 2);

// Dölj ytterligare en metabox.
add_filter('revisionary_modularity_hidden_metaboxes', function (array $ids) {
    $ids[] = 'acf-group_67065157310c7'; // Inställningar lista
    return $ids;
});
```
