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

_Mis à jour le 2026-11-29 17:54 UTC — 191 mesures, 128/1381 étapes pertinentes mesurées (1442 étapes depuis `7.0.0`, jusqu’à [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1))._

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
    line [0, 0, 0, 0.02, 0.02, 0.02, 0.03, 0.03, 0.03, 0.03, 0.03, -4.13, -4.05, -4.03, -4, -3.99, -3.97, -3.97, -3.96, -3.96, -3.96, -3.87, -3.86, -3.44, -3.45, -3.44, -3.44, -3.44]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [-0, -0, -0, 0.58, 0.33, 0.67, 0.5, 0.46, 0.46, 0.59, 0.59, 5.22, 4.04, 3.91, 2.18, 1.76, 1.49, 1.37, 1.09, 2.02, -0.95, -1.52, 0.13, 1.52, 0.96, 1.97, 1.03, 1.78]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +0.5 % | -21.8 % | 128 |
| doctrine-orm | `4487f85040` | -6.5 % | +3.4 % | 128 |
| drupal | `2d587c5351` | -4.8 % | -1.0 % | 127 |
| guzzle-promises | `094d0ec418` | -0.6 % | +10.0 % | 128 |
| laravel | `1449bf2410` | -2.9 % | -14.8 % | 127 |
| monolog | `d7059e4c69` | -4.2 % | -9.0 % | 128 |
| php-parser | `9e33da9553` | -2.9 % | +10.2 % | 127 |
| phpunit | `4821376960` | -3.5 % | +20.3 % | 128 |
| psl | `f537759b58` | -1.9 % | +17.7 % | 127 |
| symfony | `bf87b9fa8f` | -7.8 % | +16.5 % | 120 |
| tempest | `8fe1705c91` | -0.3 % | +13.7 % | 127 |
| webmozarts-assert | `8a163706bb` | +2.2 % | -9.1 % | 128 |
| wordpress | `97382397b2` | -11.7 % | -6.9 % | 127 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`893a7e4e6e`](https://github.com/vimeo/psalm/commit/893a7e4e6ee7e7becc8d0332e97742a516e33d12) → [`52e2ad04da`](https://github.com/vimeo/psalm/commit/52e2ad04da2d7e4f67ddeebc9280ad330473db49) | 8 | +0.0 % / +0.0 % | -0.5 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46288503161) |
| [`ea3311c81f`](https://github.com/vimeo/psalm/commit/ea3311c81f06ed392a961bed1f993c1b76f4c2fb) → [`d53f1ab4b0`](https://github.com/vimeo/psalm/commit/d53f1ab4b07fbbddc40f78c23b8b4e55e4ac3c7b) | 64 | +0.5 % / +0.0 % | +2.8 % / -0.7 % | 57 | [run](https://github.com/orklah/psalm/actions/runs/46284027733) |
| [`e808b65039`](https://github.com/vimeo/psalm/commit/e808b6503939450c0fe304483a57dfb7f6f308d9) → [`58c5732f3c`](https://github.com/vimeo/psalm/commit/58c5732f3c620aa5f496ee5cd486fd19e6294417) | 8 | -0.0 % / +0.0 % | -0.3 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46280406776) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1) | 1442 | -12.0 % / -3.4 % | +15.7 % / +1.8 % | 1253 | [run](https://github.com/orklah/psalm/actions/runs/46277459224) |
| [`61aadf76ce`](https://github.com/vimeo/psalm/commit/61aadf76ce05b343a8b297ec4e066ae3e64e926d) → [`8cf98b0be6`](https://github.com/vimeo/psalm/commit/8cf98b0be6a3948c5d4b90e3debe06ad055b7d37) | 8 | +0.1 % / +0.0 % | -3.1 % / -3.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46262195992) |
| [`41ce4c3228`](https://github.com/vimeo/psalm/commit/41ce4c322864fb63239c6f26b3453ce6078bc491) → [`c7469147cd`](https://github.com/vimeo/psalm/commit/c7469147cde83f3e5b641c0b2d3fd9ff3379750f) | 8 | +0.0 % / -0.0 % | +0.3 % / -0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46258939521) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d) | 1436 | -12.0 % / -3.4 % | +15.7 % / +2.6 % | 1253 | [run](https://github.com/orklah/psalm/actions/runs/46257237326) |
| [`198999694c`](https://github.com/vimeo/psalm/commit/198999694cbb3774b596f19ef086a6c5ba21204d) → [`28e192b26e`](https://github.com/vimeo/psalm/commit/28e192b26ea3620aafee66f4b14b93128b90cde7) | 32 | +0.0 % / +0.0 % | -0.1 % / +0.3 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46250650297) |
| [`6555a6a331`](https://github.com/vimeo/psalm/commit/6555a6a331ddc1906a800d276b9732e8c2df0c90) → [`baa421cd0e`](https://github.com/vimeo/psalm/commit/baa421cd0eb6cbc168d3b9bec886a2aa87f4681d) | 64 | +0.2 % / +0.0 % | +1.1 % / +0.1 % | 57 | [run](https://github.com/orklah/psalm/actions/runs/46248541157) |
| [`94a53f5543`](https://github.com/vimeo/psalm/commit/94a53f55433378106c090cbe301e888e5e0e2840) → [`c658cb7432`](https://github.com/vimeo/psalm/commit/c658cb74325c72ea2abebfbf1551b402839b644b) | 64 | +0.2 % / +0.0 % | +2.4 % / -1.7 % | 59 | [run](https://github.com/orklah/psalm/actions/runs/46247599275) |
| [`9a12d1bbf5`](https://github.com/vimeo/psalm/commit/9a12d1bbf500e895699356436ef8ce830a753600) → [`7fadab3658`](https://github.com/vimeo/psalm/commit/7fadab365859ca4de9cba30e13d241736f6b88e4) | 32 | +0.0 % / +0.0 % | -0.1 % / -0.5 % | 27 | [run](https://github.com/orklah/psalm/actions/runs/46246692501) |
| [`643ffb9ec3`](https://github.com/vimeo/psalm/commit/643ffb9ec38667e2c308f992cac0d987371d1e10) → [`efe1ea9f2d`](https://github.com/vimeo/psalm/commit/efe1ea9f2d4c18225502230cd2ed43499df64b67) | 16 | +0.2 % / +0.0 % | -0.5 % / -0.1 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46246200249) |
| [`36cd311e0a`](https://github.com/vimeo/psalm/commit/36cd311e0aa11e8500f7f70dc8db657a66ae5518) → [`1af82e398d`](https://github.com/vimeo/psalm/commit/1af82e398da07db981b0e028e189f6537fcd9b9d) | 32 | +0.1 % / +0.0 % | +0.7 % / +0.4 % | 30 | [run](https://github.com/orklah/psalm/actions/runs/46245419576) |
| [`0d9d8a510a`](https://github.com/vimeo/psalm/commit/0d9d8a510a554961b74743131c5e8b09317b2dd3) → [`6453dd4871`](https://github.com/vimeo/psalm/commit/6453dd4871846daf41621adcdcb84f44536abdc8) | 16 | +0.5 % / +0.0 % | +1.2 % / -0.3 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46241495275) |
| [`2eec7861b0`](https://github.com/vimeo/psalm/commit/2eec7861b017f4135fd16814aaee1f08a884ef55) → [`22e6202a75`](https://github.com/vimeo/psalm/commit/22e6202a75c6a99ecdc0aaf1616d821428356ad5) | 32 | +0.4 % / +0.0 % | +1.5 % / -0.1 % | 31 | [run](https://github.com/orklah/psalm/actions/runs/46239722379) |
| [`6a0091d4a0`](https://github.com/vimeo/psalm/commit/6a0091d4a06ec09492ac2c308ec8defa81c89699) → [`015337b9eb`](https://github.com/vimeo/psalm/commit/015337b9eb673b08c27bafd30a1151d9f3b9ea67) | 64 | +0.2 % / +0.1 % | +0.1 % / -1.0 % | 55 | [run](https://github.com/orklah/psalm/actions/runs/46237088377) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.4 % | +14.9 % / +2.7 % | 1253 | [run](https://github.com/orklah/psalm/actions/runs/46236357881) |
| [`98a2c4834b`](https://github.com/vimeo/psalm/commit/98a2c4834bb7e0cc420de2b722636517a21d1fea) → [`4b1e0d6554`](https://github.com/vimeo/psalm/commit/4b1e0d6554a7b9424599cfe3f0f6e1a2dbfb2789) | 16 | +0.0 % / +0.0 % | +0.3 % / -0.0 % | 12 | [run](https://github.com/orklah/psalm/actions/runs/46233628004) |
| [`2e300e5a09`](https://github.com/vimeo/psalm/commit/2e300e5a09fc947728fdd6d868c3c1e5e9dfb099) → [`29544165d8`](https://github.com/vimeo/psalm/commit/29544165d80685c5f2b538fe23cc67782069ea7b) | 8 | +0.0 % / +0.0 % | +0.2 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46230834357) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a) | 1434 | -12.0 % / -3.4 % | +14.0 % / +2.7 % | 1253 | [run](https://github.com/orklah/psalm/actions/runs/46230001165) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14234](https://github.com/vimeo/psalm/pull/14234) | 2026-11-23 | Report the functions and classes of extensions composer.json doesn't … | +0.1 % | +0.2 % | amphp-amp +0.8 % | [1](https://github.com/orklah/psalm/actions/runs/46290536781) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |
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
| [#14717](https://github.com/vimeo/psalm/pull/14717) | 2026-11-23 | Suggest a trait method's purity annotation for every class using it | +0.0 % | +0.3 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46239316598) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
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
| [#15430](https://github.com/vimeo/psalm/pull/15430) | 2026-11-29 | Read an offset of an iterable from its array and its Traversable | -0.0 % | -0.1 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46274569685) [2](https://github.com/orklah/psalm/actions/runs/46285952284) |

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
| [#15321](https://github.com/vimeo/psalm/pull/15321) | 2026-11-29 | fix(constants): a circular class constant as a template default no lo… | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46212947245) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-29 17:54:06 | control (repeat a measured step) | [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d) → [`05a1f10b78`](https://github.com/vimeo/psalm/commit/05a1f10b78f9591ce9c921ccca21b78432f43def) | -0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46291679376) |
| 2026-11-29 17:48:47 | control (repeat a measured step) | [`abfaaa3d34`](https://github.com/vimeo/psalm/commit/abfaaa3d344f9675c6ef4debb185174987f95f55) → [`dcef125000`](https://github.com/vimeo/psalm/commit/dcef12500009901f02cf12c425419019c1113f30) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46291121051) |
| 2026-11-29 17:42:39 | step (inside an unexplained span) | [`7baa8fca24`](https://github.com/vimeo/psalm/commit/7baa8fca249145685a02a95f90ba3c47c0089097) → [`81915eedc9`](https://github.com/vimeo/psalm/commit/81915eedc9ad8084fa0e0424dd7610fc94c2f5bd) | +0.1 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46290536781) |
| 2026-11-29 17:36:17 | step (inside an unexplained span) | [`76a1af5ed9`](https://github.com/vimeo/psalm/commit/76a1af5ed968a312b394b1084fd6b5403352ddaf) → [`0acd2ab6a8`](https://github.com/vimeo/psalm/commit/0acd2ab6a8287c40ca6145102bb03d677a795c21) | +0.0 % | -0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46290065677) |
| 2026-11-29 17:31:23 | step (inside an unexplained span) | [`6486030122`](https://github.com/vimeo/psalm/commit/6486030122eeb34b94a31df3e3d0d1374d3d1c5f) → [`de12308c21`](https://github.com/vimeo/psalm/commit/de12308c21827982d69dd0c670a7e61f03234f64) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46289557898) |
| 2026-11-29 17:25:56 | step (random unmeasured step) | [`e91e0f8269`](https://github.com/vimeo/psalm/commit/e91e0f82695c29c79f2a20641cef318c1cf205bf) → [`455cf3c31a`](https://github.com/vimeo/psalm/commit/455cf3c31a516d66941e816c65317e97994d6925) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46289074196) |
| 2026-11-29 17:20:39 | span (8 steps) | [`893a7e4e6e`](https://github.com/vimeo/psalm/commit/893a7e4e6ee7e7becc8d0332e97742a516e33d12) → [`52e2ad04da`](https://github.com/vimeo/psalm/commit/52e2ad04da2d7e4f67ddeebc9280ad330473db49) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46288503161) |
| 2026-11-29 17:14:38 | step (random unmeasured step) | [`09dabd85f1`](https://github.com/vimeo/psalm/commit/09dabd85f1b4d062d91476a9f5cfd34df36c9881) → [`839e1ce7fc`](https://github.com/vimeo/psalm/commit/839e1ce7fc79c29d514247effa2e77901079cdae) | -0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46287990903) |
| 2026-11-29 17:09:15 | step (random unmeasured step) | [`2b7fdf617e`](https://github.com/vimeo/psalm/commit/2b7fdf617eb1cfdf5061100dab42145c5d1eaae6) → [`a1b7721ac0`](https://github.com/vimeo/psalm/commit/a1b7721ac079f0b5ebee5135d28e70a9b24b959b) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46287452810) |
| 2026-11-29 17:03:34 | step (random unmeasured step) | [`590874d99a`](https://github.com/vimeo/psalm/commit/590874d99afc3ab520adf3efc1dc6cd1c5742ff7) → [`13cef32ea8`](https://github.com/vimeo/psalm/commit/13cef32ea89a3189b7767e9896d11e3c2c262734) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46286977284) |
| 2026-11-29 16:58:40 | step (random unmeasured step) | [`abfaaa3d34`](https://github.com/vimeo/psalm/commit/abfaaa3d344f9675c6ef4debb185174987f95f55) → [`dcef125000`](https://github.com/vimeo/psalm/commit/dcef12500009901f02cf12c425419019c1113f30) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46286424230) |
| 2026-11-29 16:52:23 | control (repeat a measured step) | [`49b269e2cb`](https://github.com/vimeo/psalm/commit/49b269e2cb6991f69ecd50947be4d5961b4d7ef1) → [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46285952284) |
| 2026-11-29 16:47:11 | step (inside an unexplained span) | [`c60bbe5337`](https://github.com/vimeo/psalm/commit/c60bbe5337887a2ba2760e67f05ce48a42a58386) → [`42482e049d`](https://github.com/vimeo/psalm/commit/42482e049dd4d18476529bc0333528fd970c98bc) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46285509122) |
| 2026-11-29 16:42:20 | step (inside an unexplained span) | [`3654f9e5dc`](https://github.com/vimeo/psalm/commit/3654f9e5dcd7d1524c0cd6eea59edd9af87090f8) → [`ff19e60ab9`](https://github.com/vimeo/psalm/commit/ff19e60ab9c1916cf6b504f570fd50c325bff3af) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46284990921) |
| 2026-11-29 16:36:38 | step (inside an unexplained span) | [`a0ee964f68`](https://github.com/vimeo/psalm/commit/a0ee964f6886442fa0ec71f1ea5ded8558d002da) → [`9d51050938`](https://github.com/vimeo/psalm/commit/9d51050938c73b2b85c423c733f8f7b195dd3619) | -0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46284505995) |
| 2026-11-29 16:31:35 | span (64 steps) | [`ea3311c81f`](https://github.com/vimeo/psalm/commit/ea3311c81f06ed392a961bed1f993c1b76f4c2fb) → [`d53f1ab4b0`](https://github.com/vimeo/psalm/commit/d53f1ab4b07fbbddc40f78c23b8b4e55e4ac3c7b) | +0.5 % | +2.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46284027733) |
| 2026-11-29 16:26:28 | step (random unmeasured step) | [`f90a682cfd`](https://github.com/vimeo/psalm/commit/f90a682cfd61acbd1e5c39e6c09161a48f91b371) → [`24520ca4af`](https://github.com/vimeo/psalm/commit/24520ca4afdd47c344201ad4079906a25a351e68) | -0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46283509332) |
| 2026-11-29 16:20:59 | step (random unmeasured step) | [`fec85636e2`](https://github.com/vimeo/psalm/commit/fec85636e2ade37e8b9b7c27e8226fbce79c0608) → [`5f0ce2db89`](https://github.com/vimeo/psalm/commit/5f0ce2db893168182924b79aa4eab009a2f58110) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46283063559) |
| 2026-11-29 16:16:18 | step (inside an unexplained span) | [`ade7db4d9c`](https://github.com/vimeo/psalm/commit/ade7db4d9c520b1cc675d15e24449db97fce3b46) → [`d1a385634e`](https://github.com/vimeo/psalm/commit/d1a385634e9ddc9e9d8d25160f2f8bed072f8083) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46282584597) |
| 2026-11-29 16:11:17 | step (random unmeasured step) | [`db2ad24315`](https://github.com/vimeo/psalm/commit/db2ad243155cfcfe4f54bc968f6d28a4c5589708) → [`a0b087cda3`](https://github.com/vimeo/psalm/commit/a0b087cda34b9a9cf4931426bbfc640505e98fa8) | +0.0 % | +0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46282050227) |

<!-- generated:end -->
