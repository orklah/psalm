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

_Mis à jour le 2026-11-29 11:10 UTC — 133 mesures, 81/1375 étapes pertinentes mesurées (1436 étapes depuis `7.0.0`, jusqu’à [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d))._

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
    line [0, 0, 0, 0, 0, 0, 0.01, 0.01, 0.01, 0.01, 0.01, -4.15, -4.08, -4.08, -4.05, -4.04, -4.04, -4.04, -4.03, -4.03, -4.03, -4.03, -4.02, -3.54, -3.54, -3.54, -3.54, -3.53]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [-0, -0, -0, -0, -0, 0.18, -0.69, -1.05, -1.05, -0.28, -0.28, 3.77, 1.93, 2.1, 0.87, 0.88, 0.75, 0.75, 0.75, 0.61, -2.32, -2.14, -0.9, -0.73, -1.25, -1.17, -2.08, -0.57]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | -0.2 % | -6.3 % | 81 |
| doctrine-orm | `4487f85040` | -6.6 % | +4.4 % | 81 |
| drupal | `2d587c5351` | -4.6 % | +5.1 % | 80 |
| guzzle-promises | `094d0ec418` | -0.8 % | +1.1 % | 81 |
| laravel | `1449bf2410` | -2.8 % | -3.1 % | 80 |
| monolog | `d7059e4c69` | -3.3 % | -9.5 % | 81 |
| php-parser | `9e33da9553` | -3.3 % | -6.0 % | 80 |
| phpunit | `4821376960` | -3.6 % | +8.9 % | 81 |
| psl | `f537759b58` | -2.0 % | +15.7 % | 80 |
| symfony | `bf87b9fa8f` | -7.9 % | +9.6 % | 73 |
| tempest | `8fe1705c91` | -0.3 % | +10.5 % | 80 |
| webmozarts-assert | `8a163706bb` | +1.8 % | -21.2 % | 81 |
| wordpress | `97382397b2` | -12.0 % | -14.3 % | 80 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`198999694c`](https://github.com/vimeo/psalm/commit/198999694cbb3774b596f19ef086a6c5ba21204d) → [`28e192b26e`](https://github.com/vimeo/psalm/commit/28e192b26ea3620aafee66f4b14b93128b90cde7) | 32 | +0.0 % / +0.0 % | -0.1 % / +0.3 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46250650297) |
| [`6555a6a331`](https://github.com/vimeo/psalm/commit/6555a6a331ddc1906a800d276b9732e8c2df0c90) → [`baa421cd0e`](https://github.com/vimeo/psalm/commit/baa421cd0eb6cbc168d3b9bec886a2aa87f4681d) | 64 | +0.2 % / +0.0 % | +1.1 % / -0.1 % | 60 | [run](https://github.com/orklah/psalm/actions/runs/46248541157) |
| [`94a53f5543`](https://github.com/vimeo/psalm/commit/94a53f55433378106c090cbe301e888e5e0e2840) → [`c658cb7432`](https://github.com/vimeo/psalm/commit/c658cb74325c72ea2abebfbf1551b402839b644b) | 64 | +0.2 % / +0.0 % | +2.4 % / -1.2 % | 60 | [run](https://github.com/orklah/psalm/actions/runs/46247599275) |
| [`9a12d1bbf5`](https://github.com/vimeo/psalm/commit/9a12d1bbf500e895699356436ef8ce830a753600) → [`7fadab3658`](https://github.com/vimeo/psalm/commit/7fadab365859ca4de9cba30e13d241736f6b88e4) | 32 | +0.0 % / +0.0 % | -0.1 % / -0.5 % | 28 | [run](https://github.com/orklah/psalm/actions/runs/46246692501) |
| [`643ffb9ec3`](https://github.com/vimeo/psalm/commit/643ffb9ec38667e2c308f992cac0d987371d1e10) → [`efe1ea9f2d`](https://github.com/vimeo/psalm/commit/efe1ea9f2d4c18225502230cd2ed43499df64b67) | 16 | +0.2 % / +0.0 % | -0.5 % / +0.0 % | 15 | [run](https://github.com/orklah/psalm/actions/runs/46246200249) |
| [`36cd311e0a`](https://github.com/vimeo/psalm/commit/36cd311e0aa11e8500f7f70dc8db657a66ae5518) → [`1af82e398d`](https://github.com/vimeo/psalm/commit/1af82e398da07db981b0e028e189f6537fcd9b9d) | 32 | +0.1 % / +0.0 % | +0.7 % / +0.4 % | 30 | [run](https://github.com/orklah/psalm/actions/runs/46245419576) |
| [`0d9d8a510a`](https://github.com/vimeo/psalm/commit/0d9d8a510a554961b74743131c5e8b09317b2dd3) → [`6453dd4871`](https://github.com/vimeo/psalm/commit/6453dd4871846daf41621adcdcb84f44536abdc8) | 16 | +0.5 % / +0.0 % | +1.2 % / +0.0 % | 15 | [run](https://github.com/orklah/psalm/actions/runs/46241495275) |
| [`2eec7861b0`](https://github.com/vimeo/psalm/commit/2eec7861b017f4135fd16814aaee1f08a884ef55) → [`22e6202a75`](https://github.com/vimeo/psalm/commit/22e6202a75c6a99ecdc0aaf1616d821428356ad5) | 32 | +0.4 % / +0.0 % | +1.5 % / +0.0 % | 32 | [run](https://github.com/orklah/psalm/actions/runs/46239722379) |
| [`6a0091d4a0`](https://github.com/vimeo/psalm/commit/6a0091d4a06ec09492ac2c308ec8defa81c89699) → [`015337b9eb`](https://github.com/vimeo/psalm/commit/015337b9eb673b08c27bafd30a1151d9f3b9ea67) | 64 | +0.2 % / +0.1 % | +0.1 % / -1.7 % | 56 | [run](https://github.com/orklah/psalm/actions/runs/46237088377) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.5 % | +14.9 % / -0.4 % | 1294 | [run](https://github.com/orklah/psalm/actions/runs/46236357881) |
| [`98a2c4834b`](https://github.com/vimeo/psalm/commit/98a2c4834bb7e0cc420de2b722636517a21d1fea) → [`4b1e0d6554`](https://github.com/vimeo/psalm/commit/4b1e0d6554a7b9424599cfe3f0f6e1a2dbfb2789) | 16 | +0.0 % / +0.0 % | +0.3 % / +0.5 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46233628004) |
| [`2e300e5a09`](https://github.com/vimeo/psalm/commit/2e300e5a09fc947728fdd6d868c3c1e5e9dfb099) → [`29544165d8`](https://github.com/vimeo/psalm/commit/29544165d80685c5f2b538fe23cc67782069ea7b) | 8 | +0.0 % / +0.0 % | +0.2 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46230834357) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.5 % | +14.0 % / -0.4 % | 1294 | [run](https://github.com/orklah/psalm/actions/runs/46230001165) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.5 % | +14.4 % / -0.4 % | 1294 | [run](https://github.com/orklah/psalm/actions/runs/46229249216) |
| [`f8bb22ab63`](https://github.com/vimeo/psalm/commit/f8bb22ab6334fde4140c535fd669f6ace56e01ee) → [`3a44f1c28e`](https://github.com/vimeo/psalm/commit/3a44f1c28e4a3855d77b64f43dc60e2bd466d4bd) | 16 | +0.0 % / +0.0 % | +0.1 % / +0.1 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46227782232) |
| [`4469b8569d`](https://github.com/vimeo/psalm/commit/4469b8569d7ecf713b034da6bc71583e7781fa6e) → [`fdaf68d911`](https://github.com/vimeo/psalm/commit/fdaf68d91103c5e1c9203c36bd6536bac6acdce7) | 32 | +0.1 % / +0.0 % | +0.5 % / -0.4 % | 31 | [run](https://github.com/orklah/psalm/actions/runs/46225949565) |
| [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) → [`50b544001a`](https://github.com/vimeo/psalm/commit/50b544001a08bf4ccc52abfb75b92d8761932be5) | 8 | +0.0 % / +0.0 % | -0.2 % / -0.4 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46224410703) |
| [`f9c2a56b71`](https://github.com/vimeo/psalm/commit/f9c2a56b71efcadd0c05658f6fb5b38bf9b0ee29) → [`306b998fcd`](https://github.com/vimeo/psalm/commit/306b998fcd46b5ac90d9edb3b000f698ff0b631b) | 32 | -0.0 % / +0.0 % | +0.6 % / +0.3 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46220662124) |
| [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7320ad4dc8`](https://github.com/vimeo/psalm/commit/7320ad4dc8925074699366814eeef1abc4cb9e13) | 32 | +0.1 % / +0.0 % | -0.5 % / -0.6 % | 28 | [run](https://github.com/orklah/psalm/actions/runs/46216941885) |
| [`12b26e8a5f`](https://github.com/vimeo/psalm/commit/12b26e8a5fd15ddc70523877367539ab0a7e1c3b) → [`0d31b05c3b`](https://github.com/vimeo/psalm/commit/0d31b05c3bb0a99c3af9f5e8dd12761314d812fd) | 8 | +0.0 % / +0.0 % | +0.6 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46215619936) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |
| [#13911](https://github.com/vimeo/psalm/pull/13911) | 2026-11-16 | Analyse property hook bodies | +0.0 % | -0.6 % | tempest +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46253307713) |
| [#14172](https://github.com/vimeo/psalm/pull/14172) | 2026-11-18 | Make what symfony/yaml parses with PARSE_OBJECT an unserialize sink | +0.0 % | +0.4 % | tempest +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46243995946) |
| [#14027](https://github.com/vimeo/psalm/pull/14027) | 2026-11-17 | Forget property items a called method writes | +0.0 % | +0.0 % | doctrine-orm +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46237481741) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#14170](https://github.com/vimeo/psalm/pull/14170) | 2026-11-20 | Trust the server a request reaches when the URL's host matches a list… | +0.0 % | -0.1 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46221678587) |
| [#14717](https://github.com/vimeo/psalm/pull/14717) | 2026-11-23 | Suggest a trait method's purity annotation for every class using it | +0.0 % | +0.3 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46239316598) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#15315](https://github.com/vimeo/psalm/pull/15315) | 2026-11-29 | fix(extensions): defined() of a class constant guards the extension o… | +0.0 % | +0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213345011) |
| [#13069](https://github.com/vimeo/psalm/pull/13069) | 2026-11-02 | Fix: code used only from `__destruct` and other magic methods is repo… | +0.0 % | -0.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46243153451) |
| [#13611](https://github.com/vimeo/psalm/pull/13611) | 2026-11-13 | Report calls of @psalm-cli-only code from code that may not run from … | +0.0 % | -0.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46228853701) |
| [#13274](https://github.com/vimeo/psalm/pull/13274) | 2026-11-08 | fix(destructuring): report MixedAssignment for a mixed value destruct… | +0.0 % | +0.2 % | laravel +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46245839609) |
| [#15331](https://github.com/vimeo/psalm/pull/15331) | 2026-11-28 | Forget the detached mark of a reference when it is rebound or released | +0.0 % | +0.1 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198278309) |
| [#13211](https://github.com/vimeo/psalm/pull/13211) | 2026-11-07 | fix(inheritance): compare constructors that override an abstract cons… | +0.0 % | +0.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46223188992) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#14593](https://github.com/vimeo/psalm/pull/14593) | 2026-11-24 | fix(constants): a class constant fetched on a variable of several cla… | -0.0 % | -0.5 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46255370560) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | -0.0 % | -0.2 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198778455) |
| [#15081](https://github.com/vimeo/psalm/pull/15081) | 2026-11-26 | Report always-exiting functions with a native return type on PHP 8.1 | -0.0 % | -0.1 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46244479593) |
| [#14387](https://github.com/vimeo/psalm/pull/14387) | 2026-11-20 | Stop looking for by-reference closures inside the arrays and objects … | -0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46252837242) |
| [`56ae7b1079`](https://github.com/vimeo/psalm/commit/56ae7b107913d18925fa0ed7b30b6d1fdbd233cf) | 2026-11-26 | Check PSR-4 for test classes in CI and fix the 21 that fail it (#1476… | -0.0 % | -0.2 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46235328320) |
| [`dc7e1f4b1e`](https://github.com/vimeo/psalm/commit/dc7e1f4b1e7140e072fb0ce67f2be16287e7f935) | 2026-11-15 | Update the files composer build generates | -0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46254878468) |
| [#14307](https://github.com/vimeo/psalm/pull/14307) | 2026-11-20 | Share the integer comparison narrowing of the two simple reconcilers | -0.0 % | +0.5 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46234896830) |
| [#15367](https://github.com/vimeo/psalm/pull/15367) | 2026-11-28 | Don't narrow the receiver of a method call when an argument writes it… | -0.0 % | +0.2 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46214226689) [2](https://github.com/orklah/psalm/actions/runs/46218303172) |
| [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | 2026-11-28 | Update the files composer build generates | -0.0 % | -0.1 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46197340235) |
| [#15191](https://github.com/vimeo/psalm/pull/15191) | 2026-11-29 | fix(array_map): infer the zip of arrays that aren't sealed shapes | -0.0 % | -0.1 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46240989329) |
| [#14625](https://github.com/vimeo/psalm/pull/14625) | 2026-11-27 | fix(templates): the class-string of a template's bound only may be th… | -0.0 % | -0.2 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46248056289) |
| [#14191](https://github.com/vimeo/psalm/pull/14191) | 2026-11-18 | Fix master CI: keep declared assertions of a call compared strictly t… | -0.0 % | -0.5 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46247124852) |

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
| [#14172](https://github.com/vimeo/psalm/pull/14172) | 2026-11-18 | Make what symfony/yaml parses with PARSE_OBJECT an unserialize sink | +0.0 % | +0.4 % | tempest +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46243995946) |
| [#12916](https://github.com/vimeo/psalm/pull/12916) | 2026-11-11 | fix(try): the variables of every catch count when the try always exits | +0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46221300316) |
| [#12686](https://github.com/vimeo/psalm/pull/12686) | 2026-11-15 | fix(foreach): a mixed value iterated by foreach may still be empty af… | +0.0 % | +0.4 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46224785017) |
| [#14717](https://github.com/vimeo/psalm/pull/14717) | 2026-11-23 | Suggest a trait method's purity annotation for every class using it | +0.0 % | +0.3 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46239316598) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-29 11:10:41 | step (inside an unexplained span) | [`9c567a0b32`](https://github.com/vimeo/psalm/commit/9c567a0b32b1d18810a5c372d29a531a07b6801b) → [`498cb95efa`](https://github.com/vimeo/psalm/commit/498cb95efa0ced010cbed84b63a62d8a177b01b3) | -0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46255370560) |
| 2026-11-29 11:03:54 | step (inside an unexplained span) | [`9f7ac6c56c`](https://github.com/vimeo/psalm/commit/9f7ac6c56c01bc3263f9d89a75accd79453ec8cc) → [`dc7e1f4b1e`](https://github.com/vimeo/psalm/commit/dc7e1f4b1e7140e072fb0ce67f2be16287e7f935) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46254878468) |
| 2026-11-29 10:58:06 | step (inside an unexplained span) | [`ebbabfec57`](https://github.com/vimeo/psalm/commit/ebbabfec5798df5c6dec86322db661a82a4f031c) → [`674344a362`](https://github.com/vimeo/psalm/commit/674344a362e6121ffae867be4966092f152b544a) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46254490596) |
| 2026-11-29 10:53:07 | step (inside an unexplained span) | [`4d47c27119`](https://github.com/vimeo/psalm/commit/4d47c2711982e283a4a9e8d033897121f468f7cf) → [`cf242652aa`](https://github.com/vimeo/psalm/commit/cf242652aaddf5b47bb34a16d3ff22615d529cd0) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46254102556) |
| 2026-11-29 10:48:18 | step (inside an unexplained span) | [`c3efa8a4e6`](https://github.com/vimeo/psalm/commit/c3efa8a4e6225a5b92210a2902c516af5c3525b1) → [`7c342e56e8`](https://github.com/vimeo/psalm/commit/7c342e56e843bbca040323b44f04671cb67e8b00) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46253771114) |
| 2026-11-29 10:44:08 | step (inside an unexplained span) | [`e00e3942dd`](https://github.com/vimeo/psalm/commit/e00e3942ddc9ec3231c4834402def317fe1cc95f) → [`bb46ef4db9`](https://github.com/vimeo/psalm/commit/bb46ef4db99a2b9e232d949f146b8094524f5965) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46253307713) |
| 2026-11-29 10:38:19 | step (inside an unexplained span) | [`017882b099`](https://github.com/vimeo/psalm/commit/017882b09924d037af809160b620ca9cbc36154f) → [`532f358404`](https://github.com/vimeo/psalm/commit/532f35840470b4b78ceb9d16398a841b036d1190) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46252837242) |
| 2026-11-29 10:32:38 | step (inside an unexplained span) | [`ac9a3f113c`](https://github.com/vimeo/psalm/commit/ac9a3f113ca27c95188ee77e59c451d6f9bb8f5f) → [`6555a6a331`](https://github.com/vimeo/psalm/commit/6555a6a331ddc1906a800d276b9732e8c2df0c90) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46252417262) |
| 2026-11-29 10:27:33 | step (inside an unexplained span) | [`25ba25278f`](https://github.com/vimeo/psalm/commit/25ba25278f297e9723fe41929abd4ddbac3e0466) → [`f9f92ac7f7`](https://github.com/vimeo/psalm/commit/f9f92ac7f799c344ab5fb7fd2667abe586841b9f) | +0.1 % | -1.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46252028674) |
| 2026-11-29 10:22:45 | control (repeat a measured step) | [`fbc79d4592`](https://github.com/vimeo/psalm/commit/fbc79d45923b4af30cb9fbff2cc9402994861f41) → [`cbc265e9de`](https://github.com/vimeo/psalm/commit/cbc265e9def69f17c02bd05cd78b37c234a70afb) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46251570313) |
| 2026-11-29 10:17:16 | step (inside an unexplained span) | [`40f73cb1ed`](https://github.com/vimeo/psalm/commit/40f73cb1ed0fd7f7d4f7c5fb2a05a7d625427152) → [`1be6e367ba`](https://github.com/vimeo/psalm/commit/1be6e367ba239389b5b7f2dab0e41f4142d3323e) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46251105274) |
| 2026-11-29 10:11:41 | span (32 steps) | [`198999694c`](https://github.com/vimeo/psalm/commit/198999694cbb3774b596f19ef086a6c5ba21204d) → [`28e192b26e`](https://github.com/vimeo/psalm/commit/28e192b26ea3620aafee66f4b14b93128b90cde7) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46250650297) |
| 2026-11-29 10:06:19 | step (random unmeasured step) | [`c4969463bf`](https://github.com/vimeo/psalm/commit/c4969463bfdb36d2f8cc21c7a3c4321eacb0dd61) → [`86d15050de`](https://github.com/vimeo/psalm/commit/86d15050defa1b47e042145553db58d27ac37d55) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46250165082) |
| 2026-11-29 10:00:36 | step (inside an unexplained span) | [`170604f933`](https://github.com/vimeo/psalm/commit/170604f933a29577a974cc315250054dce27a4b6) → [`de40f7b366`](https://github.com/vimeo/psalm/commit/de40f7b3667c27a536d72a010d421cdc176bac3f) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46249746379) |
| 2026-11-29 09:55:13 | step (random unmeasured step) | [`47549a1f74`](https://github.com/vimeo/psalm/commit/47549a1f742217b21b49ca5681a6763c9a8580f1) → [`c3d2a411c2`](https://github.com/vimeo/psalm/commit/c3d2a411c283d4e207f4ea17e509f4d05dd29654) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46249400368) |
| 2026-11-29 09:50:51 | step (random unmeasured step) | [`a2afff4a9b`](https://github.com/vimeo/psalm/commit/a2afff4a9b8153c0a9d80444e1903d98fbfebe21) → [`9212b2f4af`](https://github.com/vimeo/psalm/commit/9212b2f4af5604d0d10c5d47b257a76f8bc7f1d2) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46248971479) |
| 2026-11-29 09:45:27 | span (64 steps) | [`6555a6a331`](https://github.com/vimeo/psalm/commit/6555a6a331ddc1906a800d276b9732e8c2df0c90) → [`baa421cd0e`](https://github.com/vimeo/psalm/commit/baa421cd0eb6cbc168d3b9bec886a2aa87f4681d) | +0.2 % | +1.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46248541157) |
| 2026-11-29 09:40:11 | step (inside an unexplained span) | [`ed72af728c`](https://github.com/vimeo/psalm/commit/ed72af728cbdfeb8cbeb77ed2704de164283afa3) → [`6c0cb61c5a`](https://github.com/vimeo/psalm/commit/6c0cb61c5aece0e03deb7d50805a0dd8f197414e) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46248056289) |
| 2026-11-29 09:34:11 | span (64 steps) | [`94a53f5543`](https://github.com/vimeo/psalm/commit/94a53f55433378106c090cbe301e888e5e0e2840) → [`c658cb7432`](https://github.com/vimeo/psalm/commit/c658cb74325c72ea2abebfbf1551b402839b644b) | +0.2 % | +2.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46247599275) |
| 2026-11-29 09:28:46 | step (inside an unexplained span) | [`efe1ea9f2d`](https://github.com/vimeo/psalm/commit/efe1ea9f2d4c18225502230cd2ed43499df64b67) → [`f3d08eb723`](https://github.com/vimeo/psalm/commit/f3d08eb723f12149d88792c64dc14a8940689743) | -0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46247124852) |

<!-- generated:end -->
