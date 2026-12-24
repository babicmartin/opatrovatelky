# Architektúra dátovej vrstvy

Záväzné pravidlá pre `app/Model/Repository`, `app/Model/Query` a `app/Model/DTO`. Prechod na ne je dokončený (25. 12. 2026), nový kód ich dodržiava od začiatku. Dôvody a priebeh sú vo [workflow/_active/_repository](../../workflow/_active/_repository/ANALYZA_A_WORKFLOW.md).

Vzor: `app/Model/Query/Family/FamilyCountQuery.php` (počty), `app/Model/Repository/MissingRegistryRepository.php` (záznamy).

## Vrstvy

```
Presenter / Control          číta požiadavku, overí právo, zloží Filter, pridá odkazy
   │
   ├─ Repository             jedna tabuľka: detail, vytvorenie, zápis, soft delete
   ├─ Query                  iba čítanie: zoznam, prehľad, štatistika
   │    ├─ Filter            čo sa hľadá
   │    └─ SqlConditions     Filter → WHERE + parametre
   └─ Service                pravidlo alebo viac krokov naraz
         │
        DTO                  čo vrstvy vracajú
```

| Trieda | Umiestnenie | Vracia | Nesmie |
|---|---|---|---|
| `FamilyRepository` | `app/Model/Repository/` | DTO alebo `null`, `int` ID, `bool` | čítať zoznamy cudzích tabuliek, meniť inú tabuľku |
| `FamilyListQuery`, `FamilyCountQuery` | `app/Model/Query/Family/` | `PagedResult<DTO>`, `list<DTO>` | zapisovať |
| `FamilyListFilter` | `app/Model/Query/Family/` | – | poznať SQL ani požiadavku |
| `FamilyListRow`, `FamilyDetail` | `app/Model/DTO/Family/` | – | siahať do databázy |
| `StatusCount`, `CountryCount` | `app/Model/DTO/Stats/` | – | obsahovať odkaz alebo CSS triedu |
| `OptionRepository`, `Codelist` | `app/Model/Repository/`, `app/Model/Enum/Codelist/` | `array<int, string>` | – |
| `FamilyType`, `TurnusStatus` | `app/Model/Enum/<Doména>/` | – | – |

Register: `*Repository` a `*Query` sa registrujú samy cez `search` v `config/services.neon`.

## Kam to patrí

| Potrebujem | Miesto |
|---|---|
| Načítať alebo uložiť jeden záznam | Repository |
| Zoznam s filtrom alebo stránkovaním | ListFilter + ListQuery + ListRow |
| Počty, súčty | CountQuery s `GROUP BY` |
| Počty podľa stavu alebo krajiny | CountQuery cez spoločnú `LookupCountQuery` |
| `<select>` z číselníka | `OptionRepository::findOptions()`, nový číselník je ďalší prípad enumu `Codelist` |
| `<select>` s osobou | Repository tabuľky, z ktorej osoba je: `UserRepository::findOptions()`, `FamilyRepository::findOptionsFor*()`, `BabysitterRepository::findOptionsFor*()`; vždy s ID uloženým v zázname |
| Filter, ktorý ponúka iba to, čo je v zozname | Query domény (`TurnusFilterOptionQuery`, `FamilyListQuery::findCities()`) |
| Pravidlo („faktúra je neuhradená“) | Service alebo metóda enumu, raz |
| Pravidlo „kto smie tento záznam“ | `App\Model\Security\Authorization\*AccessPolicy` |
| Odkaz, CSS trieda, `12 MB`, `Nahraté 1.2.` | Control alebo šablóna, odkaz z kontrolky cez `{plink}` |
| Farba z databázy | šablóna, `style={['background-color' => $row->statusColor]}`, nikdy `\|noescape` |
| Zápis do viacerých tabuliek alebo riadkov | Service alebo Repository v `$database->transaction()` |

## Pravidlá

### Výstupy

1. Riadok s viac ako jedným údajom je DTO: `final readonly class`, verejné vlastnosti v konštruktore, žiadne gettery navyše.
2. Pole zostáva iba pri `array<int, string>` (`id => názov`), `list<int>` a `list<string>`. Formuláre Nette ho potrebujú.
3. `array<string, mixed>` sa z verejnej metódy nevracia.
4. `ActiveRow`, `Row` ani `Selection` z Repository a Query nevychádzajú. Prevod je na jednom mieste: metóda `createRow()`, pri jedinom dopyte stačí funkcia v `array_map()`.
5. Názvy: `id`, `<vec>Id`, `<vec>Name`, `statusId`, `statusLabel`, `statusColor`. Vždy camelCase.
6. DTO môže mať metódu, ktorá odpovedá iba zo svojich údajov (`MissingRegistryRecord::covers()`).
7. Prázdny text je `''`, chýbajúci dátum `null`. Tak to dnes čakajú šablóny a formuláre.

### Vstupy

8. Nad tri filtre alebo pri stránkovaní vždy Filter + `PageRequest`. Vo Filtri `null` znamená „nezadané“.
9. Filter skladá presenter alebo kontrolka z už otypovaných parametrov akcie. Typ záznamu (rodina, projekt) určuje kód, nie požiadavka.
10. Zápis z formulára prijíma formulárové DTO z `App\Model\Form\DTO`. Stĺpce vypisuje Repository menovite. ID záznamu je samostatný argument overený na serveri, nikdy hodnota zo skrytého poľa. Formulár, ktorý sa ukladá po poliach, nemá DTO ani metódu zápisu v Repository: vytvorí ho `BaseFormFactory::createAutosave()` a zapisuje `AutosaveFieldUpdateService`. Zápis celého formulára sa doň nepridáva (SEC-009).
11. Žiadne `&$premenná`.

### SQL

12. Jedna tabuľka → `Selection`. Viac tabuliek → SQL v Query s krátkymi aliasmi (`f`, `c`, `p`).
13. Stĺpce a tabuľky z `TableMap`, hodnoty cez `?`. Poradie z enumu alebo `match`. Parameter podmienky je `literal-string`, takže premennú z požiadavky PHPStan do SQL nepustí.
14. Podmienky zoznamu sú v jednej metóde `createConditions()` a používa ich počet aj výber.
15. Dopyt nesmie byť v cykle ani v `array_map`. Počty cez `GROUP BY`, popisy hromadne cez `WHERE id IN (?)`.

### Bezpečnosť

16. Záznam sa načítava cez vlastníka, ak ho má: `findDocument($dir, $ownerId, $id)`. Pri presune sa podmienka nesmie stratiť.
17. Obmedzenie viditeľnosti (`TodoViewer`) je povinný argument Query aj Repository, nie voliteľný filter. Vytvára ho iba policy z prihláseného používateľa a pravidlo je raz, v `TodoVisibilityConditionsFactory`.
18. Repository ani Query sa nepýta na rolu. Právo overí vstupný bod a policy.

## Použité a zamietnuté vzory

| Vzor | Rozhodnutie |
|---|---|
| QueryFilter | Áno, ako `*ListFilter` pre konkrétny zoznam. |
| Builder | Áno, iba `SqlConditions` pre `WHERE`. Skladanie celého `SELECT` by zakrylo jednoduché SQL. |
| Query object | Áno, oddeľuje čítanie zoznamov od zápisu. |
| DTO | Áno, pravidlá 1 až 7. |
| Factory na DTO | Nie, ak sa iba prekladá riadok z databázy: `new` patrí k dopytu do `find()` alebo `createRow()`. Ak to isté DTO skladajú dve miesta z rovnakých stĺpcov, zlúči sa celý dopyt (`CompanyListQuery`). Áno, ak skladanie obsahuje pravidlo, výpočet alebo formátovanie: samostatná trieda bez prístupu do databázy v `app/Model/Service` (`HhsPresentationDataFactory`, `MissingCalendarBuilder`). |
| Strategy | Iba kde sú skutočné varianty, napríklad popis záznamu podľa tabuľky v evidencii zmien. |
| Univerzálny filter pre všetky tabuľky | Nie. Každý zoznam filtruje iné stĺpce a stratil by sa typ. |
| Specification | Nie. Päť rovností spojených `AND` ju nepotrebuje. |
| ORM, entity pre každú tabuľku | Nie. Databáza nemá cudzie kľúče. Vrstva Entity + Factory bola 24. 12. 2026 odstránená, nahrádzajú ju DTO. |
| Interface ku každému repozitáru | Nie. Implementácia je jedna a testy bežia nad skutočnou databázou. |

## Pred a po

### Zoznam rodín

Pred, `FamilyListControl` (skrátené):

```php
$pageCount = 1;
$totalCount = 0;
$this->rows = $this->familyRepository->findFamilyRows(
	$this->page, self::ITEMS_PER_PAGE, $this->countryId, $this->statusId, $this->partnerId,
	$this->firstLetter, $this->city, $this->userId, $pageCount, $totalCount,
);
```

Po:

```php
$result = $this->familyListQuery->find($this->filter, new PageRequest($this->page, self::ITEMS_PER_PAGE));
$template->rows = $result->items;
$template->resultCount = $result->totalCount;
```

V šablóne `{$row['surname']}` → `{$row->surname}` a nad cyklom `{varType App\Model\DTO\Family\FamilyListRow[] $rows}`.

`ProjectListControl` použije tú istú Query s `FamilyType::PROJECT`.

### Počty podľa stavu

Pred: jeden dopyt na stavy a jeden na každý stav, spolu 9 pre rodiny a 9 pre projekty. Po: jeden dopyt, `$familyCountQuery->countByStatus(FamilyType::FAMILY)`. Odkaz pridá šablóna:

```latte
<a href="{plink :Admin:Family:default, status: $item->id}">{$item->title}</a>
```

## Kontrolný zoznam pred odovzdaním

- [ ] Trieda má jednu úlohu podľa tabuľky vrstiev.
- [ ] Verejná metóda nevracia `array<string, mixed>`, `Row` ani `ActiveRow`.
- [ ] Žiadny dopyt v cykle, počet dopytov je zmeraný (`tests/Support/PHPUnit/QueryCounter.php`).
- [ ] Žiadna CSS trieda, odkaz ani formátovanie pre obrazovku.
- [ ] Podmienky na vlastníka, zmazané a viditeľné záznamy sú rovnaké ako predtým.
- [ ] Stará metóda aj jej nepoužité pomocné metódy sú preč.
- [ ] Šablóna je vykreslená testom aspoň s jedným riadkom.
- [ ] PHPStan level 8, `latte-lint`, testy domény.
