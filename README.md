# Historique des perfs de Psalm master

Mesure en continu les étapes de l’historique first-parent de `vimeo/psalm` master depuis `7.0.0` (surtout des merges de PR), chacune contre son premier parent, avec le harness `bin/perf` de vimeo/psalm master (même corpus, base et head côte à côte sur le même runner). Les résultats s’accumulent dans `data/`, la chronologie est dans `timeline.json` et ci-dessous.

## Fonctionnement

`.github/workflows/perf-history.yml` tourne en continu, une seule mesure à la fois (groupe de concurrence `perf-history`) : chaque run enregistré relance le suivant, et un cron toutes les 5 minutes reprend la main si la chaîne s’arrête. `bin/pick.php` choisit quoi mesurer, dans cet ordre :

1. **confirm** : une étape suspecte sur une seule mesure est re-mesurée (jusqu’à 4 fois) ;
2. **queued** : les entrées de `queue.json`, dans l’ordre, chacune jusqu’à `times` mesures (2 par défaut). `head` seul mesure une étape contre son premier parent, `base` + `head` un intervalle. Une entrée servie peut rester dans le fichier ;
3. **step (new merge)** : les étapes non mesurées des dernières 6 h, la plus récente d’abord (pour alerter vite sur les nouveaux merges ; au-delà, elles rejoignent le tirage) ;
4. tirage aléatoire :
   - 7 % **control** : re-mesure d’une étape déjà mesurée ;
   - 3 % **aa** : le même commit des deux côtés, pour mesurer le bruit ;
   - 15 % **span** : un intervalle de 8 à 64 étapes, ou tout depuis `7.0.0` (une fois sur cinq) ;
   - sinon **step** : une étape non mesurée, prise 6 fois sur 10 dans un span dont les étapes mesurées n’expliquent pas l’écart.

**Versions figées** : tout l’historique tourne en PHP 8.5 (des commits de mi-novembre plantent en 8.6 sur la dépréciation de `SORT_LOCALE_STRING`), et le corpus (projets et leurs `ref`) est toujours celui de `bin/perf/corpus.yml` sur master au moment du run, quel que soit l’âge des commits mesurés. Les dépendances de Psalm comme celles des projets sont résolues au moment du run, les mêmes pour base et head (sauf si le `composer.json` de Psalm diffère entre les deux).

Les étapes qui ne touchent que `docs/`, `tests/`, `.github/`, `.agents/`, `skills/`, `bin/perf/` ou des `.md` sont ignorées.

**Raisons d’alerte** (sur une mesure) : un projet à plus de +2 % de mémoire Psalm, la moyenne des projets à plus de +1 % de mémoire ou +5 % de temps, ou head qui plante ou dépasse le temps alors que base passe. Une raison est **confirmée** quand elle apparaît sur au moins 2 mesures et sur la majorité ; le workflow ouvre alors une issue sur ce fork (une par étape, `alerted.json` garde la trace).

**Effets** : log du ratio head/base par projet, moyenné sur les mesures de l’étape ; l’indice d’une étape est la moyenne sur les projets (chaque projet pèse autant). Seules les mesures sur la `ref` actuelle d’un projet du corpus comptent : un projet mis à jour dans `corpus.yml` repart de zéro.

Lancer une mesure à la main : `gh workflow run perf-history.yml --repo orklah/psalm --ref perf-history -f base=<sha> -f head=<sha>`.

Les seuils et les parts du tirage sont en tête de `bin/lib.php` et `bin/pick.php`.

<!-- generated:start -->

_Mis à jour le 2026-11-29 08:44 UTC — 106 mesures, 61/1375 étapes pertinentes mesurées (1436 étapes depuis `7.0.0`, jusqu’à [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d))._

Bruit mesuré (A/A, 3 mesures) : écart-type 0.00 % en mémoire, 0.22 % en temps.

## Régressions confirmées

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures | Raisons |
|---|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) | mb:drupal |

## À confirmer

Rien en attente.

## Courbes cumulées (étapes mesurées seulement)

Somme des effets des étapes mesurées, moyenne sur les projets (chaque projet pèse autant), en fin de journée.

```mermaid
xychart-beta
    title "Mémoire cumulée depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, -4.16, -4.16, -4.16, -4.16, -4.15, -4.15, -4.15, -4.14, -4.14, -4.14, -4.14, -4.13, -3.65, -3.65, -3.65, -3.65, -3.64]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [-0, -0, -0, -0, -0, 0.03, -0.64, -0.47, -0.47, 0.3, 0.3, 4.37, 4.08, 4.49, 4.49, 4.5, 4.5, 4.5, 4.73, 4.59, 1.54, 1.48, 3.47, 3.63, 3.42, 3.71, 2.76, 4.35]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | -0.3 % | -7.5 % | 61 |
| doctrine-orm | `4487f85040` | -6.6 % | +5.6 % | 61 |
| drupal | `2d587c5351` | -4.6 % | +1.0 % | 60 |
| guzzle-promises | `094d0ec418` | -0.9 % | +21.1 % | 61 |
| laravel | `1449bf2410` | -2.9 % | +1.4 % | 60 |
| monolog | `d7059e4c69` | -3.4 % | -5.0 % | 61 |
| php-parser | `9e33da9553` | -3.3 % | +12.1 % | 60 |
| phpunit | `4821376960` | -3.7 % | +15.2 % | 61 |
| psl | `f537759b58` | -2.0 % | +21.0 % | 60 |
| symfony | `bf87b9fa8f` | -7.9 % | +15.2 % | 52 |
| tempest | `8fe1705c91` | -0.8 % | +9.4 % | 60 |
| webmozarts-assert | `8a163706bb` | +1.5 % | -13.3 % | 61 |
| wordpress | `97382397b2` | -12.0 % | -16.2 % | 60 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`0d9d8a510a`](https://github.com/vimeo/psalm/commit/0d9d8a510a554961b74743131c5e8b09317b2dd3) → [`6453dd4871`](https://github.com/vimeo/psalm/commit/6453dd4871846daf41621adcdcb84f44536abdc8) | 16 | +0.5 % / +0.0 % | +1.2 % / +0.0 % | 15 | [run](https://github.com/orklah/psalm/actions/runs/46241495275) |
| [`2eec7861b0`](https://github.com/vimeo/psalm/commit/2eec7861b017f4135fd16814aaee1f08a884ef55) → [`22e6202a75`](https://github.com/vimeo/psalm/commit/22e6202a75c6a99ecdc0aaf1616d821428356ad5) | 32 | +0.4 % / +0.0 % | +1.5 % / +0.0 % | 32 | [run](https://github.com/orklah/psalm/actions/runs/46239722379) |
| [`6a0091d4a0`](https://github.com/vimeo/psalm/commit/6a0091d4a06ec09492ac2c308ec8defa81c89699) → [`015337b9eb`](https://github.com/vimeo/psalm/commit/015337b9eb673b08c27bafd30a1151d9f3b9ea67) | 64 | +0.2 % / +0.0 % | +0.1 % / -0.2 % | 58 | [run](https://github.com/orklah/psalm/actions/runs/46237088377) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.6 % | +14.9 % / +4.5 % | 1314 | [run](https://github.com/orklah/psalm/actions/runs/46236357881) |
| [`98a2c4834b`](https://github.com/vimeo/psalm/commit/98a2c4834bb7e0cc420de2b722636517a21d1fea) → [`4b1e0d6554`](https://github.com/vimeo/psalm/commit/4b1e0d6554a7b9424599cfe3f0f6e1a2dbfb2789) | 16 | +0.0 % / +0.0 % | +0.3 % / +0.5 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46233628004) |
| [`2e300e5a09`](https://github.com/vimeo/psalm/commit/2e300e5a09fc947728fdd6d868c3c1e5e9dfb099) → [`29544165d8`](https://github.com/vimeo/psalm/commit/29544165d80685c5f2b538fe23cc67782069ea7b) | 8 | +0.0 % / +0.0 % | +0.2 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46230834357) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.6 % | +14.0 % / +4.5 % | 1314 | [run](https://github.com/orklah/psalm/actions/runs/46230001165) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.6 % | +14.4 % / +4.5 % | 1314 | [run](https://github.com/orklah/psalm/actions/runs/46229249216) |
| [`f8bb22ab63`](https://github.com/vimeo/psalm/commit/f8bb22ab6334fde4140c535fd669f6ace56e01ee) → [`3a44f1c28e`](https://github.com/vimeo/psalm/commit/3a44f1c28e4a3855d77b64f43dc60e2bd466d4bd) | 16 | +0.0 % / +0.0 % | +0.1 % / -0.1 % | 15 | [run](https://github.com/orklah/psalm/actions/runs/46227782232) |
| [`4469b8569d`](https://github.com/vimeo/psalm/commit/4469b8569d7ecf713b034da6bc71583e7781fa6e) → [`fdaf68d911`](https://github.com/vimeo/psalm/commit/fdaf68d91103c5e1c9203c36bd6536bac6acdce7) | 32 | +0.1 % / +0.0 % | +0.5 % / -0.4 % | 31 | [run](https://github.com/orklah/psalm/actions/runs/46225949565) |
| [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) → [`50b544001a`](https://github.com/vimeo/psalm/commit/50b544001a08bf4ccc52abfb75b92d8761932be5) | 8 | +0.0 % / +0.0 % | -0.2 % / -0.4 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46224410703) |
| [`f9c2a56b71`](https://github.com/vimeo/psalm/commit/f9c2a56b71efcadd0c05658f6fb5b38bf9b0ee29) → [`306b998fcd`](https://github.com/vimeo/psalm/commit/306b998fcd46b5ac90d9edb3b000f698ff0b631b) | 32 | -0.0 % / +0.0 % | +0.6 % / +0.3 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46220662124) |
| [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7320ad4dc8`](https://github.com/vimeo/psalm/commit/7320ad4dc8925074699366814eeef1abc4cb9e13) | 32 | +0.1 % / +0.0 % | -0.5 % / -0.3 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46216941885) |
| [`12b26e8a5f`](https://github.com/vimeo/psalm/commit/12b26e8a5fd15ddc70523877367539ab0a7e1c3b) → [`0d31b05c3b`](https://github.com/vimeo/psalm/commit/0d31b05c3bb0a99c3af9f5e8dd12761314d812fd) | 8 | +0.0 % / +0.0 % | +0.6 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46215619936) |
| [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) → [`a7ac8403d5`](https://github.com/vimeo/psalm/commit/a7ac8403d50a1b90bc59d90b4057498ec340f83e) | 10 | +0.0 % / -0.0 % | -0.6 % / -1.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46212547889) |
| [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) → [`a7ac8403d5`](https://github.com/vimeo/psalm/commit/a7ac8403d50a1b90bc59d90b4057498ec340f83e) | 10 | +0.0 % / -0.0 % | -0.9 % / -1.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46212068202) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) | 130 | +0.3 % / -0.0 % | +2.6 % / +0.1 % | 123 | [run](https://github.com/orklah/psalm/actions/runs/46211667956) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) | 130 | +0.3 % / -0.0 % | +1.6 % / +0.1 % | 123 | [run](https://github.com/orklah/psalm/actions/runs/46211223711) |
| [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) → [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) | 201 | +0.2 % / +0.5 % | +4.3 % / +2.1 % | 179 | [run](https://github.com/orklah/psalm/actions/runs/46210812795) |
| [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) → [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) | 201 | +0.2 % / +0.5 % | +5.1 % / +2.1 % | 179 | [run](https://github.com/orklah/psalm/actions/runs/46210373177) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14027](https://github.com/vimeo/psalm/pull/14027) | 2026-11-17 | Forget property items a called method writes | +0.0 % | +0.0 % | doctrine-orm +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46237481741) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#14170](https://github.com/vimeo/psalm/pull/14170) | 2026-11-20 | Trust the server a request reaches when the URL's host matches a list… | +0.0 % | -0.1 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46221678587) |
| [#14717](https://github.com/vimeo/psalm/pull/14717) | 2026-11-23 | Suggest a trait method's purity annotation for every class using it | +0.0 % | +0.3 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46239316598) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#15315](https://github.com/vimeo/psalm/pull/15315) | 2026-11-29 | fix(extensions): defined() of a class constant guards the extension o… | +0.0 % | +0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213345011) |
| [#13069](https://github.com/vimeo/psalm/pull/13069) | 2026-11-02 | Fix: code used only from `__destruct` and other magic methods is repo… | +0.0 % | -0.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46243153451) |
| [#13611](https://github.com/vimeo/psalm/pull/13611) | 2026-11-13 | Report calls of @psalm-cli-only code from code that may not run from … | +0.0 % | -0.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46228853701) |
| [#15331](https://github.com/vimeo/psalm/pull/15331) | 2026-11-28 | Forget the detached mark of a reference when it is rebound or released | +0.0 % | +0.1 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198278309) |
| [#13211](https://github.com/vimeo/psalm/pull/13211) | 2026-11-07 | fix(inheritance): compare constructors that override an abstract cons… | +0.0 % | +0.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46223188992) |
| [#13404](https://github.com/vimeo/psalm/pull/13404) | 2026-11-09 | fix(config): an issue named twice in the issueHandlers keeps what bot… | +0.0 % | +0.4 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222834414) |
| [#15365](https://github.com/vimeo/psalm/pull/15365) | 2026-11-28 | perf(loops): a property not in scope at the start of a pass doesn't t… | +0.0 % | -1.0 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46197854543) |
| [#14642](https://github.com/vimeo/psalm/pull/14642) | 2026-11-24 | fix(arrays): a write under an unknown key or an append keeps the shape | +0.0 % | +0.2 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46202630596) [2](https://github.com/orklah/psalm/actions/runs/46203054473) |
| [#15321](https://github.com/vimeo/psalm/pull/15321) | 2026-11-29 | fix(constants): a circular class constant as a template default no lo… | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46212947245) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | -0.0 % | -0.2 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198778455) |
| [`56ae7b1079`](https://github.com/vimeo/psalm/commit/56ae7b107913d18925fa0ed7b30b6d1fdbd233cf) | 2026-11-26 | Check PSR-4 for test classes in CI and fix the 21 that fail it (#1476… | -0.0 % | -0.2 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46235328320) |
| [#14307](https://github.com/vimeo/psalm/pull/14307) | 2026-11-20 | Share the integer comparison narrowing of the two simple reconcilers | -0.0 % | +0.5 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46234896830) |
| [#15367](https://github.com/vimeo/psalm/pull/15367) | 2026-11-28 | Don't narrow the receiver of a method call when an argument writes it… | -0.0 % | +0.2 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46214226689) [2](https://github.com/orklah/psalm/actions/runs/46218303172) |
| [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | 2026-11-28 | Update the files composer build generates | -0.0 % | -0.1 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46197340235) |
| [#15191](https://github.com/vimeo/psalm/pull/15191) | 2026-11-29 | fix(array_map): infer the zip of arrays that aren't sealed shapes | -0.0 % | -0.1 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46240989329) |
| [#14417](https://github.com/vimeo/psalm/pull/14417) | 2026-11-21 | Report only the ternary's own negated condition as redundant | -0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46226612951) |
| [#14607](https://github.com/vimeo/psalm/pull/14607) | 2026-11-23 | fix(arrays): a destructuring condition rules out the null a null valu… | -0.0 % | +0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46232030362) |
| [#15248](https://github.com/vimeo/psalm/pull/15248) | 2026-11-29 | fix(types): an addition or subtraction with an unbounded side may ove… | -0.0 % | -0.0 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46237877679) [2](https://github.com/orklah/psalm/actions/runs/46242660383) |
| [#13286](https://github.com/vimeo/psalm/pull/13286) | 2026-11-14 | fix(isset): isset() on a typed property of a class without a construc… | -0.0 % | -0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46217942889) |
| [`1b108d28a5`](https://github.com/vimeo/psalm/commit/1b108d28a5a9259de8ca916ae3a533124980dc10) | 2026-11-24 | Update the files composer build generates | -0.0 % | +0.3 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216055004) [2](https://github.com/orklah/psalm/actions/runs/46227269821) |
| [#13793](https://github.com/vimeo/psalm/pull/13793) | 2026-11-15 | Keep getter results after calls to methods whose body writes nothing | -0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46220325545) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#14307](https://github.com/vimeo/psalm/pull/14307) | 2026-11-20 | Share the integer comparison narrowing of the two simple reconcilers | -0.0 % | +0.5 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46234896830) |
| [#14824](https://github.com/vimeo/psalm/pull/14824) | 2026-11-24 | Report MixedArrayAccess when a non-empty offset check is stored in a … | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222439503) |
| [#14321](https://github.com/vimeo/psalm/pull/14321) | 2026-11-22 | fix(stubs): strtolower and mb_strtolower of string literals are the l… | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46228121305) |
| [#15321](https://github.com/vimeo/psalm/pull/15321) | 2026-11-29 | fix(constants): a circular class constant as a template default no lo… | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46212947245) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15315](https://github.com/vimeo/psalm/pull/15315) | 2026-11-29 | fix(extensions): defined() of a class constant guards the extension o… | +0.0 % | +0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213345011) |
| [#13793](https://github.com/vimeo/psalm/pull/13793) | 2026-11-15 | Keep getter results after calls to methods whose body writes nothing | -0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46220325545) |
| [#13404](https://github.com/vimeo/psalm/pull/13404) | 2026-11-09 | fix(config): an issue named twice in the issueHandlers keeps what bot… | +0.0 % | +0.4 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222834414) |
| [#12916](https://github.com/vimeo/psalm/pull/12916) | 2026-11-11 | fix(try): the variables of every catch count when the try always exits | +0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46221300316) |
| [#12686](https://github.com/vimeo/psalm/pull/12686) | 2026-11-15 | fix(foreach): a mixed value iterated by foreach may still be empty af… | +0.0 % | +0.4 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46224785017) |
| [#14717](https://github.com/vimeo/psalm/pull/14717) | 2026-11-23 | Suggest a trait method's purity annotation for every class using it | +0.0 % | +0.3 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46239316598) |
| [#12597](https://github.com/vimeo/psalm/pull/12597) | 2026-11-14 | Narrow a string to empty or non-empty from strlen() compared with 0 o… | +0.0 % | +0.3 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46228530811) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-29 08:44:00 | step (inside an unexplained span) | [`8034cee047`](https://github.com/vimeo/psalm/commit/8034cee04778a64b51da611b2fa3cb49fcbaf18f) → [`58c1da044e`](https://github.com/vimeo/psalm/commit/58c1da044e484231362ae14f6ac061d3718887e2) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46243541531) |
| 2026-11-29 08:38:06 | step (inside an unexplained span) | [`9d63df1aa7`](https://github.com/vimeo/psalm/commit/9d63df1aa73e887619cd8d0778792c0e89cc4cce) → [`d1acfe3ffa`](https://github.com/vimeo/psalm/commit/d1acfe3ffa0fdadc24087565dd2b6bb00c649bf7) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46243153451) |
| 2026-11-29 08:33:12 | control (repeat a measured step) | [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) → [`c5032797ab`](https://github.com/vimeo/psalm/commit/c5032797ab25277b8cf7a59e724595ebf8fca08b) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46242660383) |
| 2026-11-29 08:27:04 | step (random unmeasured step) | [`4d96f7d068`](https://github.com/vimeo/psalm/commit/4d96f7d068c7cc1e74c9abd8e0ab19f48fb77cd9) → [`60790a1e2f`](https://github.com/vimeo/psalm/commit/60790a1e2fbceed13d75fb1035713493d4c235f1) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46242266374) |
| 2026-11-29 08:22:07 | step (inside an unexplained span) | [`d3902cf7f4`](https://github.com/vimeo/psalm/commit/d3902cf7f4bd7874334de1242178b2e7abee60f2) → [`5dd0d7e94b`](https://github.com/vimeo/psalm/commit/5dd0d7e94b998d8e098838e4a0f26a24dc9537d6) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46241864970) |
| 2026-11-29 08:17:05 | span (16 steps) | [`0d9d8a510a`](https://github.com/vimeo/psalm/commit/0d9d8a510a554961b74743131c5e8b09317b2dd3) → [`6453dd4871`](https://github.com/vimeo/psalm/commit/6453dd4871846daf41621adcdcb84f44536abdc8) | +0.5 % | +1.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46241495275) |
| 2026-11-29 08:12:23 | step (new merge) | [`c5032797ab`](https://github.com/vimeo/psalm/commit/c5032797ab25277b8cf7a59e724595ebf8fca08b) → [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d) | -0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46240989329) |
| 2026-11-29 08:05:56 | step (inside an unexplained span) | [`46f46df54c`](https://github.com/vimeo/psalm/commit/46f46df54cd40f23fcf4385d52e27354d9002577) → [`a27121b474`](https://github.com/vimeo/psalm/commit/a27121b474e034cd3b6500e64f15edbb5cecd7ea) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46240493227) |
| 2026-11-29 07:59:46 | step (inside an unexplained span) | [`28f56ddbea`](https://github.com/vimeo/psalm/commit/28f56ddbeaf6bc0a28a2f5cffdb50e9d2cacb164) → [`0a22657a03`](https://github.com/vimeo/psalm/commit/0a22657a03a08ffcbefcd802fed6bc3335299ee7) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46240178769) |
| 2026-11-29 07:55:16 | span (32 steps) | [`2eec7861b0`](https://github.com/vimeo/psalm/commit/2eec7861b017f4135fd16814aaee1f08a884ef55) → [`22e6202a75`](https://github.com/vimeo/psalm/commit/22e6202a75c6a99ecdc0aaf1616d821428356ad5) | +0.4 % | +1.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46239722379) |
| 2026-11-29 07:49:07 | step (inside an unexplained span) | [`c1497871ec`](https://github.com/vimeo/psalm/commit/c1497871ec7a911f9c31d21c27ee1d84b95d0726) → [`af3730b436`](https://github.com/vimeo/psalm/commit/af3730b4364198d3306f9f4e26977126830067c8) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46239316598) |
| 2026-11-29 07:43:43 | step (inside an unexplained span) | [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) → [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) | +0.0 % | -3.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46238360694) |
| 2026-11-29 07:31:01 | step (new merge) | [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) → [`c5032797ab`](https://github.com/vimeo/psalm/commit/c5032797ab25277b8cf7a59e724595ebf8fca08b) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46237877679) |
| 2026-11-29 07:24:43 | step (random unmeasured step) | [`49a8baef0a`](https://github.com/vimeo/psalm/commit/49a8baef0a907bfaeb399a19e2dfa7341d2aaae8) → [`ba7b329de4`](https://github.com/vimeo/psalm/commit/ba7b329de4811f7c823b3fe5e4e68d5ea0143a36) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46237481741) |
| 2026-11-29 07:19:41 | span (64 steps) | [`6a0091d4a0`](https://github.com/vimeo/psalm/commit/6a0091d4a06ec09492ac2c308ec8defa81c89699) → [`015337b9eb`](https://github.com/vimeo/psalm/commit/015337b9eb673b08c27bafd30a1151d9f3b9ea67) | +0.2 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46237088377) |
| 2026-11-29 07:14:37 | span (since 7.0.0) | [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | -12.0 % | +14.9 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46236357881) |
| 2026-11-29 07:05:00 | step (random unmeasured step) | [`f5972400de`](https://github.com/vimeo/psalm/commit/f5972400de89a71567dc45962fcbbc5753b936b1) → [`90c927a07e`](https://github.com/vimeo/psalm/commit/90c927a07e78236d5edd3f99cf0a0c742e85f316) | +0.0 % | +1.0 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46236174273) |
| 2026-11-29 07:02:39 | step (inside an unexplained span) | [`0d7dbef3bc`](https://github.com/vimeo/psalm/commit/0d7dbef3bc27a226fc3059fc3c05931c5b66e3d8) → [`f33a7452f9`](https://github.com/vimeo/psalm/commit/f33a7452f94f8ebdbff3706dc06a2f1df2a46d8d) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46235774695) |
| 2026-11-29 06:57:13 | step (random unmeasured step) | [`d0c96caaae`](https://github.com/vimeo/psalm/commit/d0c96caaae3a9623dabbc7937457a1b612cc807f) → [`56ae7b1079`](https://github.com/vimeo/psalm/commit/56ae7b107913d18925fa0ed7b30b6d1fdbd233cf) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46235328320) |
| 2026-11-29 06:50:57 | step (random unmeasured step) | [`ffbeec6216`](https://github.com/vimeo/psalm/commit/ffbeec6216fd1a1a9d4fc4ff37d0392e9dad410f) → [`79abaa83c4`](https://github.com/vimeo/psalm/commit/79abaa83c4ada0492389985afa619a730ada0fea) | -0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46234896830) |

<!-- generated:end -->
