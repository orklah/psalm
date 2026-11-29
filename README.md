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

_Mis à jour le 2026-11-29 19:30 UTC — 208 mesures, 140/1381 étapes pertinentes mesurées (1442 étapes depuis `7.0.0`, jusqu’à [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1))._

Bruit mesuré (A/A, 4 mesures) : écart-type 0.00 % en mémoire, 0.25 % en temps.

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
    line [0, 0, 0, 0.02, 0.02, 0.02, 0.03, 0.03, 0.03, 0.03, 0.03, -4.13, -4.05, -4.03, -4, -3.99, -3.97, -3.96, -3.93, -3.93, -3.93, -3.83, -3.83, -3.41, -3.37, -3.37, -3.37, -3.37]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [-0, -0, -0, 0.58, 0.33, 0.51, 0.24, 0.39, 0.39, 0.57, 0.57, 5.2, 4.02, 3.25, 1.52, 1.11, 0.84, 0.72, 0.18, 1.1, -1.42, -2.37, -0.73, 0.57, -0.05, -0.51, -1.42, -1.03]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +0.5 % | -22.7 % | 140 |
| doctrine-orm | `4487f85040` | -6.5 % | +3.2 % | 140 |
| drupal | `2d587c5351` | -4.1 % | -9.2 % | 139 |
| guzzle-promises | `094d0ec418` | -0.6 % | +1.1 % | 140 |
| laravel | `1449bf2410` | -2.8 % | -16.0 % | 139 |
| monolog | `d7059e4c69` | -4.1 % | -2.8 % | 140 |
| php-parser | `9e33da9553` | -2.9 % | +1.3 % | 139 |
| phpunit | `4821376960` | -3.5 % | +21.4 % | 140 |
| psl | `f537759b58` | -1.9 % | +13.9 % | 139 |
| symfony | `bf87b9fa8f` | -8.0 % | +16.0 % | 132 |
| tempest | `8fe1705c91` | -0.2 % | -0.4 % | 139 |
| webmozarts-assert | `8a163706bb` | +2.4 % | -7.8 % | 140 |
| wordpress | `97382397b2` | -11.6 % | -6.9 % | 139 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`0db54a1e4f`](https://github.com/vimeo/psalm/commit/0db54a1e4f7b3772eb3862d460e4b78d0cafdf0a) → [`c51febc2e1`](https://github.com/vimeo/psalm/commit/c51febc2e1bac2dc41852369994a87e86878d854) | 64 | +0.5 % / +0.0 % | +0.6 % / +0.0 % | 60 | [run](https://github.com/orklah/psalm/actions/runs/46298677545) |
| [`f25564bc9a`](https://github.com/vimeo/psalm/commit/f25564bc9a5dcd8b5ad39856699956bbe663ef32) → [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) | 32 | +0.0 % / +0.0 % | +1.4 % / +0.3 % | 31 | [run](https://github.com/orklah/psalm/actions/runs/46295345099) |
| [`893a7e4e6e`](https://github.com/vimeo/psalm/commit/893a7e4e6ee7e7becc8d0332e97742a516e33d12) → [`52e2ad04da`](https://github.com/vimeo/psalm/commit/52e2ad04da2d7e4f67ddeebc9280ad330473db49) | 8 | +0.0 % / +0.0 % | -0.5 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46288503161) |
| [`ea3311c81f`](https://github.com/vimeo/psalm/commit/ea3311c81f06ed392a961bed1f993c1b76f4c2fb) → [`d53f1ab4b0`](https://github.com/vimeo/psalm/commit/d53f1ab4b07fbbddc40f78c23b8b4e55e4ac3c7b) | 64 | +0.5 % / +0.0 % | +2.8 % / -0.7 % | 57 | [run](https://github.com/orklah/psalm/actions/runs/46284027733) |
| [`e808b65039`](https://github.com/vimeo/psalm/commit/e808b6503939450c0fe304483a57dfb7f6f308d9) → [`58c5732f3c`](https://github.com/vimeo/psalm/commit/58c5732f3c620aa5f496ee5cd486fd19e6294417) | 8 | -0.0 % / +0.0 % | -0.3 % / +0.4 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46280406776) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1) | 1442 | -12.0 % / -3.4 % | +15.7 % / -1.0 % | 1241 | [run](https://github.com/orklah/psalm/actions/runs/46277459224) |
| [`61aadf76ce`](https://github.com/vimeo/psalm/commit/61aadf76ce05b343a8b297ec4e066ae3e64e926d) → [`8cf98b0be6`](https://github.com/vimeo/psalm/commit/8cf98b0be6a3948c5d4b90e3debe06ad055b7d37) | 8 | +0.1 % / +0.0 % | -3.1 % / -3.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46262195992) |
| [`41ce4c3228`](https://github.com/vimeo/psalm/commit/41ce4c322864fb63239c6f26b3453ce6078bc491) → [`c7469147cd`](https://github.com/vimeo/psalm/commit/c7469147cde83f3e5b641c0b2d3fd9ff3379750f) | 8 | +0.0 % / -0.0 % | +0.3 % / -0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46258939521) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d) | 1436 | -12.0 % / -3.4 % | +15.7 % / -0.2 % | 1241 | [run](https://github.com/orklah/psalm/actions/runs/46257237326) |
| [`198999694c`](https://github.com/vimeo/psalm/commit/198999694cbb3774b596f19ef086a6c5ba21204d) → [`28e192b26e`](https://github.com/vimeo/psalm/commit/28e192b26ea3620aafee66f4b14b93128b90cde7) | 32 | +0.0 % / +0.0 % | -0.1 % / +0.7 % | 28 | [run](https://github.com/orklah/psalm/actions/runs/46250650297) |
| [`6555a6a331`](https://github.com/vimeo/psalm/commit/6555a6a331ddc1906a800d276b9732e8c2df0c90) → [`baa421cd0e`](https://github.com/vimeo/psalm/commit/baa421cd0eb6cbc168d3b9bec886a2aa87f4681d) | 64 | +0.2 % / +0.0 % | +1.1 % / +0.1 % | 57 | [run](https://github.com/orklah/psalm/actions/runs/46248541157) |
| [`94a53f5543`](https://github.com/vimeo/psalm/commit/94a53f55433378106c090cbe301e888e5e0e2840) → [`c658cb7432`](https://github.com/vimeo/psalm/commit/c658cb74325c72ea2abebfbf1551b402839b644b) | 64 | +0.2 % / +0.0 % | +2.4 % / -1.7 % | 59 | [run](https://github.com/orklah/psalm/actions/runs/46247599275) |
| [`9a12d1bbf5`](https://github.com/vimeo/psalm/commit/9a12d1bbf500e895699356436ef8ce830a753600) → [`7fadab3658`](https://github.com/vimeo/psalm/commit/7fadab365859ca4de9cba30e13d241736f6b88e4) | 32 | +0.0 % / +0.0 % | -0.1 % / -0.5 % | 27 | [run](https://github.com/orklah/psalm/actions/runs/46246692501) |
| [`643ffb9ec3`](https://github.com/vimeo/psalm/commit/643ffb9ec38667e2c308f992cac0d987371d1e10) → [`efe1ea9f2d`](https://github.com/vimeo/psalm/commit/efe1ea9f2d4c18225502230cd2ed43499df64b67) | 16 | +0.2 % / +0.0 % | -0.5 % / -0.1 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46246200249) |
| [`36cd311e0a`](https://github.com/vimeo/psalm/commit/36cd311e0aa11e8500f7f70dc8db657a66ae5518) → [`1af82e398d`](https://github.com/vimeo/psalm/commit/1af82e398da07db981b0e028e189f6537fcd9b9d) | 32 | +0.1 % / +0.0 % | +0.7 % / +0.4 % | 30 | [run](https://github.com/orklah/psalm/actions/runs/46245419576) |
| [`0d9d8a510a`](https://github.com/vimeo/psalm/commit/0d9d8a510a554961b74743131c5e8b09317b2dd3) → [`6453dd4871`](https://github.com/vimeo/psalm/commit/6453dd4871846daf41621adcdcb84f44536abdc8) | 16 | +0.5 % / +0.0 % | +1.2 % / -0.3 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46241495275) |
| [`2eec7861b0`](https://github.com/vimeo/psalm/commit/2eec7861b017f4135fd16814aaee1f08a884ef55) → [`22e6202a75`](https://github.com/vimeo/psalm/commit/22e6202a75c6a99ecdc0aaf1616d821428356ad5) | 32 | +0.4 % / +0.0 % | +1.5 % / -0.1 % | 31 | [run](https://github.com/orklah/psalm/actions/runs/46239722379) |
| [`6a0091d4a0`](https://github.com/vimeo/psalm/commit/6a0091d4a06ec09492ac2c308ec8defa81c89699) → [`015337b9eb`](https://github.com/vimeo/psalm/commit/015337b9eb673b08c27bafd30a1151d9f3b9ea67) | 64 | +0.2 % / +0.1 % | +0.1 % / -1.7 % | 54 | [run](https://github.com/orklah/psalm/actions/runs/46237088377) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.4 % | +14.9 % / -0.1 % | 1241 | [run](https://github.com/orklah/psalm/actions/runs/46236357881) |
| [`98a2c4834b`](https://github.com/vimeo/psalm/commit/98a2c4834bb7e0cc420de2b722636517a21d1fea) → [`4b1e0d6554`](https://github.com/vimeo/psalm/commit/4b1e0d6554a7b9424599cfe3f0f6e1a2dbfb2789) | 16 | +0.0 % / +0.0 % | +0.3 % / -0.0 % | 12 | [run](https://github.com/orklah/psalm/actions/runs/46233628004) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14234](https://github.com/vimeo/psalm/pull/14234) | 2026-11-23 | Report the functions and classes of extensions composer.json doesn't … | +0.1 % | +0.2 % | amphp-amp +0.8 % | [1](https://github.com/orklah/psalm/actions/runs/46290536781) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |
| [#15129](https://github.com/vimeo/psalm/pull/15129) | 2026-11-26 | Keep the taints of a value narrowed to a union with a scalar part | +0.0 % | -0.3 % | symfony +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46299178985) |
| [#14283](https://github.com/vimeo/psalm/pull/14283) | 2026-11-20 | Keep references bound in a loop or branch after it | +0.0 % | -0.3 % | drupal +0.6 % | [1](https://github.com/orklah/psalm/actions/runs/46292177000) |
| [#13911](https://github.com/vimeo/psalm/pull/13911) | 2026-11-16 | Analyse property hook bodies | +0.0 % | -0.6 % | tempest +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46253307713) |
| [#12714](https://github.com/vimeo/psalm/pull/12714) | 2026-11-15 | Infer templates when invoking generic first-class callables | +0.0 % | -0.1 % | php-parser +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46256371518) |
| [#14156](https://github.com/vimeo/psalm/pull/14156) | 2026-11-18 | Report the CWE weaknesses of issues, and use the issue type as the SA… | +0.0 % | -0.4 % | guzzle-promises +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46286424230) [2](https://github.com/orklah/psalm/actions/runs/46291121051) |
| [#13297](https://github.com/vimeo/psalm/pull/13297) | 2026-11-05 | Evaluate the keys of array items passed by reference once | +0.0 % | +0.6 % | wordpress +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46255938852) |
| [#13170](https://github.com/vimeo/psalm/pull/13170) | 2026-11-08 | fix(docblock): check the classes of @global types | +0.0 % | +0.2 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46278463464) |
| [#14172](https://github.com/vimeo/psalm/pull/14172) | 2026-11-18 | Make what symfony/yaml parses with PARSE_OBJECT an unserialize sink | +0.0 % | +0.4 % | tempest +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46243995946) |
| [#14027](https://github.com/vimeo/psalm/pull/14027) | 2026-11-17 | Forget property items a called method writes | +0.0 % | +0.0 % | doctrine-orm +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46237481741) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#14170](https://github.com/vimeo/psalm/pull/14170) | 2026-11-20 | Trust the server a request reaches when the URL's host matches a list… | +0.0 % | -0.1 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46221678587) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15215](https://github.com/vimeo/psalm/pull/15215) | 2026-11-27 | Keep static intersections bound to their receiver | -0.0 % | -1.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46296378681) |
| [#14593](https://github.com/vimeo/psalm/pull/14593) | 2026-11-24 | fix(constants): a class constant fetched on a variable of several cla… | -0.0 % | -0.5 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46255370560) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | -0.0 % | -0.2 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198778455) |
| [#14981](https://github.com/vimeo/psalm/pull/14981) | 2026-11-25 | Resolve type variables where class templates are read | -0.0 % | -0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46283509332) |
| [#15242](https://github.com/vimeo/psalm/pull/15242) | 2026-11-29 | perf(language-server): read a message body at once instead of byte by… | -0.0 % | -0.0 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46261233322) [2](https://github.com/orklah/psalm/actions/runs/46291679376) |
| [#15081](https://github.com/vimeo/psalm/pull/15081) | 2026-11-26 | Report always-exiting functions with a native return type on PHP 8.1 | -0.0 % | -0.1 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46244479593) |
| [#14387](https://github.com/vimeo/psalm/pull/14387) | 2026-11-20 | Stop looking for by-reference closures inside the arrays and objects … | -0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46252837242) |
| [`56ae7b1079`](https://github.com/vimeo/psalm/commit/56ae7b107913d18925fa0ed7b30b6d1fdbd233cf) | 2026-11-26 | Check PSR-4 for test classes in CI and fix the 21 that fail it (#1476… | -0.0 % | -0.2 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46235328320) |
| [`dc7e1f4b1e`](https://github.com/vimeo/psalm/commit/dc7e1f4b1e7140e072fb0ce67f2be16287e7f935) | 2026-11-15 | Update the files composer build generates | -0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46254878468) |
| [#14307](https://github.com/vimeo/psalm/pull/14307) | 2026-11-20 | Share the integer comparison narrowing of the two simple reconcilers | -0.0 % | +0.5 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46234896830) |
| [#15367](https://github.com/vimeo/psalm/pull/15367) | 2026-11-28 | Don't narrow the receiver of a method call when an argument writes it… | -0.0 % | +0.2 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46214226689) [2](https://github.com/orklah/psalm/actions/runs/46218303172) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#13191](https://github.com/vimeo/psalm/pull/13191) | 2026-11-14 | fix(call): do not crash on a method call on a variable typed with an … | +0.0 % | +0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46282050227) |
| [#13297](https://github.com/vimeo/psalm/pull/13297) | 2026-11-05 | Evaluate the keys of array items passed by reference once | +0.0 % | +0.6 % | wordpress +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46255938852) |
| [#14307](https://github.com/vimeo/psalm/pull/14307) | 2026-11-20 | Share the integer comparison narrowing of the two simple reconcilers | -0.0 % | +0.5 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46234896830) |
| [#13665](https://github.com/vimeo/psalm/pull/13665) | 2026-11-13 | Honour FORCE_COLOR and share color detection across CLIs | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46275934768) |
| [#14824](https://github.com/vimeo/psalm/pull/14824) | 2026-11-24 | Report MixedArrayAccess when a non-empty offset check is stored in a … | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222439503) |
| [#13180](https://github.com/vimeo/psalm/pull/13180) | 2026-11-15 | fix(arrays): report an offset that can't be an array key when assigni… | +0.0 % | +0.5 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46259791211) |
| [#15184](https://github.com/vimeo/psalm/pull/15184) | 2026-11-27 | fix(array): an offset write keeps the values of the other keys possib… | +0.0 % | +0.5 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279427027) |
| [#14321](https://github.com/vimeo/psalm/pull/14321) | 2026-11-22 | fix(stubs): strtolower and mb_strtolower of string literals are the l… | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46228121305) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15315](https://github.com/vimeo/psalm/pull/15315) | 2026-11-29 | fix(extensions): defined() of a class constant guards the extension o… | +0.0 % | +0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213345011) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-29 19:30:09 | aa (same commit on both sides (noise)) | [`f7954a449b`](https://github.com/vimeo/psalm/commit/f7954a449b4648a071d5e2ef2f77d476e4b7e422) → [`f7954a449b`](https://github.com/vimeo/psalm/commit/f7954a449b4648a071d5e2ef2f77d476e4b7e422) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46300766679) |
| 2026-11-29 19:24:52 | step (inside an unexplained span) | [`ea692b86ed`](https://github.com/vimeo/psalm/commit/ea692b86ed54495d4380b1d895937e1dbaf0f35d) → [`1d11ea26c9`](https://github.com/vimeo/psalm/commit/1d11ea26c9f71d98ca64f2f4ef0a1adc6eaa576f) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46300180992) |
| 2026-11-29 19:18:48 | step (inside an unexplained span) | [`cc4500a7ab`](https://github.com/vimeo/psalm/commit/cc4500a7ab0f6fdde61774a1160239816e19a4e5) → [`08f658d025`](https://github.com/vimeo/psalm/commit/08f658d0257b61850de5beca4b57f0008d0a5636) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46299674048) |
| 2026-11-29 19:13:21 | step (inside an unexplained span) | [`5fd0cd4027`](https://github.com/vimeo/psalm/commit/5fd0cd40279739c86c0da617435762fe86180687) → [`e7c70c9a4c`](https://github.com/vimeo/psalm/commit/e7c70c9a4c3bc0206826816c18d8fb0175087c33) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46299178985) |
| 2026-11-29 19:08:19 | span (64 steps) | [`0db54a1e4f`](https://github.com/vimeo/psalm/commit/0db54a1e4f7b3772eb3862d460e4b78d0cafdf0a) → [`c51febc2e1`](https://github.com/vimeo/psalm/commit/c51febc2e1bac2dc41852369994a87e86878d854) | +0.5 % | +0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46298677545) |
| 2026-11-29 19:03:14 | step (random unmeasured step) | [`d1f30abc6b`](https://github.com/vimeo/psalm/commit/d1f30abc6b0d5ea8fbc98d8864c7974b81d2b13b) → [`c4a87ab76a`](https://github.com/vimeo/psalm/commit/c4a87ab76ae3aa75d405d51fa36e1573dcb6f4f9) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46298088154) |
| 2026-11-29 18:57:00 | step (inside an unexplained span) | [`4b13e50d24`](https://github.com/vimeo/psalm/commit/4b13e50d247647ce1fb4db6da00965636f7e0dec) → [`5698a0eb37`](https://github.com/vimeo/psalm/commit/5698a0eb3748cc8abaaddf4398419710d4750f60) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46297592274) |
| 2026-11-29 18:51:29 | step (random unmeasured step) | [`547273e5cb`](https://github.com/vimeo/psalm/commit/547273e5cb106b1038b5c82cf8a1abbe48d7c553) → [`71d71e309e`](https://github.com/vimeo/psalm/commit/71d71e309eb2b5b26726814d59ce9dbf03e67e84) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46296950540) |
| 2026-11-29 18:44:36 | step (inside an unexplained span) | [`c55db310c0`](https://github.com/vimeo/psalm/commit/c55db310c0b6e9a1cb008961a3c87d6c9084289e) → [`92b653934b`](https://github.com/vimeo/psalm/commit/92b653934bc03f483e74ff658457fe203125d186) | -0.0 % | -1.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46296378681) |
| 2026-11-29 18:38:20 | step (inside an unexplained span) | [`e808b65039`](https://github.com/vimeo/psalm/commit/e808b6503939450c0fe304483a57dfb7f6f308d9) → [`266e876dc2`](https://github.com/vimeo/psalm/commit/266e876dc228705d19131f17004c4e1ed91bebf6) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46295858641) |
| 2026-11-29 18:32:52 | span (32 steps) | [`f25564bc9a`](https://github.com/vimeo/psalm/commit/f25564bc9a5dcd8b5ad39856699956bbe663ef32) → [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) | +0.0 % | +1.4 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46295345099) |
| 2026-11-29 18:27:33 | control (repeat a measured step) | [`54a95284fc`](https://github.com/vimeo/psalm/commit/54a95284fcd13eeaa225226b22f4ef104c921b35) → [`36c827380c`](https://github.com/vimeo/psalm/commit/36c827380c598f0c3ed13bed3930d63a6fced70a) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46294751820) |
| 2026-11-29 18:21:17 | step (random unmeasured step) | [`8386149e4d`](https://github.com/vimeo/psalm/commit/8386149e4d9177655fe71f6f206ede5a6bf2eb54) → [`f3748c4444`](https://github.com/vimeo/psalm/commit/f3748c44443bc15baf9b5e14215ee9656c320f10) | -0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46294266229) |
| 2026-11-29 18:16:10 | control (repeat a measured step) | [`c3efa8a4e6`](https://github.com/vimeo/psalm/commit/c3efa8a4e6225a5b92210a2902c516af5c3525b1) → [`7c342e56e8`](https://github.com/vimeo/psalm/commit/7c342e56e843bbca040323b44f04671cb67e8b00) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46293702455) |
| 2026-11-29 18:10:23 | step (random unmeasured step) | [`9a75b79000`](https://github.com/vimeo/psalm/commit/9a75b7900080ed8272ec43c2e4c68312480a0d92) → [`c5b9236013`](https://github.com/vimeo/psalm/commit/c5b92360136afdde9ae54e054a146df9eaac4d21) | +0.0 % | -0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46293228419) |
| 2026-11-29 18:05:22 | step (inside an unexplained span) | [`d45a8ece28`](https://github.com/vimeo/psalm/commit/d45a8ece28e0af7e9e13c2be95898dc87bc5095d) → [`7f4acfdabb`](https://github.com/vimeo/psalm/commit/7f4acfdabb7c6abb10bf5131e7b65cbc84ed865d) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46292663185) |
| 2026-11-29 17:59:40 | step (inside an unexplained span) | [`57b543f6db`](https://github.com/vimeo/psalm/commit/57b543f6db9cc63dc51ea9e96d475146e946d537) → [`ad083c1440`](https://github.com/vimeo/psalm/commit/ad083c1440c33df4804e2eec6153974650c09226) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46292177000) |
| 2026-11-29 17:54:06 | control (repeat a measured step) | [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d) → [`05a1f10b78`](https://github.com/vimeo/psalm/commit/05a1f10b78f9591ce9c921ccca21b78432f43def) | -0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46291679376) |
| 2026-11-29 17:48:47 | control (repeat a measured step) | [`abfaaa3d34`](https://github.com/vimeo/psalm/commit/abfaaa3d344f9675c6ef4debb185174987f95f55) → [`dcef125000`](https://github.com/vimeo/psalm/commit/dcef12500009901f02cf12c425419019c1113f30) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46291121051) |
| 2026-11-29 17:42:39 | step (inside an unexplained span) | [`7baa8fca24`](https://github.com/vimeo/psalm/commit/7baa8fca249145685a02a95f90ba3c47c0089097) → [`81915eedc9`](https://github.com/vimeo/psalm/commit/81915eedc9ad8084fa0e0424dd7610fc94c2f5bd) | +0.1 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46290536781) |

<!-- generated:end -->
