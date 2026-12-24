## Kontrola architektúry

- Pred úpravou si prečítajte príslušné časti `CLAUDE.md` v koreňovom adresári projektu a vyhľadajte najbližšiu existujúcu implementáciu rovnakého správania.
- Pred odovzdaním skontrolujte vlastný diff oproti týmto pravidlám a vzoru. Pri zmene databázového poľa sledujte jeho cestu od migrácie cez `TableMap`, entitu a jej factory až po repozitár a dotknuté formuláre či exporty. Overte názvy, typy, prázdne hodnoty a použitie existujúcich služieb vrátane `DateService`.
- Pri formulároch skontrolujte rozdelenie práce medzi presenter, form factory a šablónu. Pri zásahu do zdieľanej služby, napríklad autosave, najprv skontrolujte jej existujúce definície a normalizáciu a overte správanie ostatných volajúcich.
- Bezpečnosť má rovnakú prioritu ako PHPStan level 8. Pri každom zmenenom vstupnom bode (`action*`, `handle*`, `createComponent*`, `onSuccess`, AJAX/autosave) overte oprávnenie na serveri, vlastníctvo záznamu pri ID z requestu a whitelist zapisovaných polí podľa sekcie „Security" v `CLAUDE.md`. Dodržujte SOLID a DRY, duplikované alebo príliš komplikované služby refaktorujte podľa sekcie „Architecture: SOLID, DRY, Refactoring".
- Po kontrole architektúry spustite PHPStan a súvisiace rozšírené testy. Chýbajúce pokrytie doplňte podľa zmeny, najmä pre mapovanie reálneho riadka, vykreslenie Latte a oprávnenia pri čítaní aj zápise.

# Komunikácia s používateľom

- V slovenčine používajte vykanie a oslovenia „Vy“, „Vám“ a „Váš“.
- Používateľ pracuje v termináli PhpStormu vo Windows. Odkazy na lokálne súbory uvádzajte aj ako samostatnú absolútnu cestu so spätnými lomkami a číslom riadka, aby sa dali otvoriť cez Ctrl + kliknutie.
