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

_Mis à jour le 2026-11-29 22:33 UTC — 239 mesures, 166/1384 étapes pertinentes mesurées (1445 étapes depuis `7.0.0`, jusqu’à [`8759576d30`](https://github.com/vimeo/psalm/commit/8759576d3068902973351d3c42b6790f54bdacc5))._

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
    line [0, 0, 0, 0.02, 0.02, 0.02, 0.03, 0.04, 0.04, 0.04, 0.04, -4.13, -4.05, -4.03, -4, -3.99, -3.96, -3.87, -3.84, -3.84, -3.84, -3.74, -3.71, -3.22, -3.19, -3.16, -3.16, -3.16]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [-0, -0, -0, 0.18, -0.07, 0.11, -0.47, -0.33, -0.33, -0.83, -0.83, 3.9, 3.04, 2.25, 0.52, -0.42, -0.68, 0.9, 0.61, 1.96, -0.58, -1.93, -0.55, 0.97, 0.05, 0.21, -0.71, -0.38]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +0.9 % | -16.1 % | 166 |
| doctrine-orm | `4487f85040` | -6.5 % | -3.1 % | 166 |
| drupal | `2d587c5351` | -4.0 % | -7.7 % | 165 |
| guzzle-promises | `094d0ec418` | -0.1 % | +0.5 % | 166 |
| laravel | `1449bf2410` | -2.8 % | -18.5 % | 165 |
| monolog | `d7059e4c69` | -3.9 % | +0.1 % | 166 |
| php-parser | `9e33da9553` | -2.9 % | +3.2 % | 165 |
| phpunit | `4821376960` | -3.5 % | +19.3 % | 166 |
| psl | `f537759b58` | -1.9 % | +15.6 % | 165 |
| symfony | `bf87b9fa8f` | -7.9 % | +14.4 % | 158 |
| tempest | `8fe1705c91` | -0.2 % | +0.1 % | 165 |
| webmozarts-assert | `8a163706bb` | +2.7 % | -11.3 % | 166 |
| wordpress | `97382397b2` | -10.6 % | +1.6 % | 165 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`4c4e41bbab`](https://github.com/vimeo/psalm/commit/4c4e41bbabe3b9936f36b754e70f4846720e7ef7) → [`56df982306`](https://github.com/vimeo/psalm/commit/56df982306138c4faee63ef656a1efab08ea9472) | 32 | +0.0 % / +0.0 % | +0.6 % / +1.1 % | 26 | [run](https://github.com/orklah/psalm/actions/runs/46312432052) |
| [`ad5cc9153f`](https://github.com/vimeo/psalm/commit/ad5cc9153f7d1df00b133dec2c9a92984a5b439a) → [`2b8aa5e5f8`](https://github.com/vimeo/psalm/commit/2b8aa5e5f8503decadea478c41af511e35b97718) | 16 | -0.1 % / +0.0 % | +0.4 % / +0.8 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46311538691) |
| [`2cdbeb0d89`](https://github.com/vimeo/psalm/commit/2cdbeb0d89db0620230647ac572843e8872f3376) → [`bd8d0f3436`](https://github.com/vimeo/psalm/commit/bd8d0f3436d9a6aad6f67e110a863c22696a6412) | 32 | +0.0 % / +0.0 % | -0.4 % / -0.1 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46306596983) |
| [`0db54a1e4f`](https://github.com/vimeo/psalm/commit/0db54a1e4f7b3772eb3862d460e4b78d0cafdf0a) → [`c51febc2e1`](https://github.com/vimeo/psalm/commit/c51febc2e1bac2dc41852369994a87e86878d854) | 64 | +0.5 % / +0.0 % | +0.6 % / -0.8 % | 59 | [run](https://github.com/orklah/psalm/actions/runs/46298677545) |
| [`f25564bc9a`](https://github.com/vimeo/psalm/commit/f25564bc9a5dcd8b5ad39856699956bbe663ef32) → [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) | 32 | +0.0 % / +0.0 % | +1.4 % / +0.3 % | 31 | [run](https://github.com/orklah/psalm/actions/runs/46295345099) |
| [`893a7e4e6e`](https://github.com/vimeo/psalm/commit/893a7e4e6ee7e7becc8d0332e97742a516e33d12) → [`52e2ad04da`](https://github.com/vimeo/psalm/commit/52e2ad04da2d7e4f67ddeebc9280ad330473db49) | 8 | +0.0 % / +0.0 % | -0.5 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46288503161) |
| [`ea3311c81f`](https://github.com/vimeo/psalm/commit/ea3311c81f06ed392a961bed1f993c1b76f4c2fb) → [`d53f1ab4b0`](https://github.com/vimeo/psalm/commit/d53f1ab4b07fbbddc40f78c23b8b4e55e4ac3c7b) | 64 | +0.5 % / +0.1 % | +2.8 % / -0.2 % | 56 | [run](https://github.com/orklah/psalm/actions/runs/46284027733) |
| [`e808b65039`](https://github.com/vimeo/psalm/commit/e808b6503939450c0fe304483a57dfb7f6f308d9) → [`58c5732f3c`](https://github.com/vimeo/psalm/commit/58c5732f3c620aa5f496ee5cd486fd19e6294417) | 8 | -0.0 % / +0.0 % | -0.3 % / +0.4 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46280406776) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1) | 1442 | -12.0 % / -3.2 % | +15.7 % / -0.3 % | 1218 | [run](https://github.com/orklah/psalm/actions/runs/46277459224) |
| [`61aadf76ce`](https://github.com/vimeo/psalm/commit/61aadf76ce05b343a8b297ec4e066ae3e64e926d) → [`8cf98b0be6`](https://github.com/vimeo/psalm/commit/8cf98b0be6a3948c5d4b90e3debe06ad055b7d37) | 8 | +0.1 % / +0.0 % | -3.1 % / -3.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46262195992) |
| [`41ce4c3228`](https://github.com/vimeo/psalm/commit/41ce4c322864fb63239c6f26b3453ce6078bc491) → [`c7469147cd`](https://github.com/vimeo/psalm/commit/c7469147cde83f3e5b641c0b2d3fd9ff3379750f) | 8 | +0.0 % / -0.0 % | +0.3 % / -0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46258939521) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d) | 1436 | -12.0 % / -3.2 % | +15.7 % / +0.5 % | 1218 | [run](https://github.com/orklah/psalm/actions/runs/46257237326) |
| [`198999694c`](https://github.com/vimeo/psalm/commit/198999694cbb3774b596f19ef086a6c5ba21204d) → [`28e192b26e`](https://github.com/vimeo/psalm/commit/28e192b26ea3620aafee66f4b14b93128b90cde7) | 32 | +0.0 % / +0.0 % | -0.1 % / +0.7 % | 28 | [run](https://github.com/orklah/psalm/actions/runs/46250650297) |
| [`6555a6a331`](https://github.com/vimeo/psalm/commit/6555a6a331ddc1906a800d276b9732e8c2df0c90) → [`baa421cd0e`](https://github.com/vimeo/psalm/commit/baa421cd0eb6cbc168d3b9bec886a2aa87f4681d) | 64 | +0.2 % / +0.0 % | +1.1 % / -0.2 % | 56 | [run](https://github.com/orklah/psalm/actions/runs/46248541157) |
| [`94a53f5543`](https://github.com/vimeo/psalm/commit/94a53f55433378106c090cbe301e888e5e0e2840) → [`c658cb7432`](https://github.com/vimeo/psalm/commit/c658cb74325c72ea2abebfbf1551b402839b644b) | 64 | +0.2 % / +0.0 % | +2.4 % / -1.7 % | 58 | [run](https://github.com/orklah/psalm/actions/runs/46247599275) |
| [`9a12d1bbf5`](https://github.com/vimeo/psalm/commit/9a12d1bbf500e895699356436ef8ce830a753600) → [`7fadab3658`](https://github.com/vimeo/psalm/commit/7fadab365859ca4de9cba30e13d241736f6b88e4) | 32 | +0.0 % / +0.0 % | -0.1 % / -0.5 % | 27 | [run](https://github.com/orklah/psalm/actions/runs/46246692501) |
| [`643ffb9ec3`](https://github.com/vimeo/psalm/commit/643ffb9ec38667e2c308f992cac0d987371d1e10) → [`efe1ea9f2d`](https://github.com/vimeo/psalm/commit/efe1ea9f2d4c18225502230cd2ed43499df64b67) | 16 | +0.2 % / +0.0 % | -0.5 % / -0.1 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46246200249) |
| [`36cd311e0a`](https://github.com/vimeo/psalm/commit/36cd311e0aa11e8500f7f70dc8db657a66ae5518) → [`1af82e398d`](https://github.com/vimeo/psalm/commit/1af82e398da07db981b0e028e189f6537fcd9b9d) | 32 | +0.1 % / +0.0 % | +0.7 % / +0.2 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46245419576) |
| [`0d9d8a510a`](https://github.com/vimeo/psalm/commit/0d9d8a510a554961b74743131c5e8b09317b2dd3) → [`6453dd4871`](https://github.com/vimeo/psalm/commit/6453dd4871846daf41621adcdcb84f44536abdc8) | 16 | +0.5 % / +0.0 % | +1.2 % / -0.3 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46241495275) |
| [`2eec7861b0`](https://github.com/vimeo/psalm/commit/2eec7861b017f4135fd16814aaee1f08a884ef55) → [`22e6202a75`](https://github.com/vimeo/psalm/commit/22e6202a75c6a99ecdc0aaf1616d821428356ad5) | 32 | +0.4 % / +0.1 % | +1.5 % / +1.6 % | 29 | [run](https://github.com/orklah/psalm/actions/runs/46239722379) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14234](https://github.com/vimeo/psalm/pull/14234) | 2026-11-23 | Report the functions and classes of extensions composer.json doesn't … | +0.1 % | +0.2 % | amphp-amp +0.8 % | [1](https://github.com/orklah/psalm/actions/runs/46290536781) |
| [#14194](https://github.com/vimeo/psalm/pull/14194) | 2026-11-19 | Keep the arrays holding an item bound by reference in sync | +0.1 % | +0.5 % | wordpress +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301888909) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |
| [`e765869f71`](https://github.com/vimeo/psalm/commit/e765869f71f6874c51aa7c8f77c797dfc8632602) | 2026-11-25 | Merge remote-tracking branch 'origin/6.x' | +0.1 % | +0.1 % | guzzle-promises +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46303467819) |
| [#15129](https://github.com/vimeo/psalm/pull/15129) | 2026-11-26 | Keep the taints of a value narrowed to a union with a scalar part | +0.0 % | -0.3 % | symfony +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46299178985) |
| [#14283](https://github.com/vimeo/psalm/pull/14283) | 2026-11-20 | Keep references bound in a loop or branch after it | +0.0 % | -0.3 % | drupal +0.6 % | [1](https://github.com/orklah/psalm/actions/runs/46292177000) |
| [#13911](https://github.com/vimeo/psalm/pull/13911) | 2026-11-16 | Analyse property hook bodies | +0.0 % | -0.6 % | tempest +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46253307713) |
| [#14521](https://github.com/vimeo/psalm/pull/14521) | 2026-11-24 | fix(stubs): urlencode() and rawurlencode() of a non-empty-string are … | +0.0 % | -0.3 % | guzzle-promises +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46313010889) |
| [#15156](https://github.com/vimeo/psalm/pull/15156) | 2026-11-27 | feat(types): keep a union of sealed array shapes apart | +0.0 % | +0.5 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301239398) |
| [#12714](https://github.com/vimeo/psalm/pull/12714) | 2026-11-15 | Infer templates when invoking generic first-class callables | +0.0 % | -0.1 % | php-parser +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46256371518) |
| [#14156](https://github.com/vimeo/psalm/pull/14156) | 2026-11-18 | Report the CWE weaknesses of issues, and use the issue type as the SA… | +0.0 % | -0.4 % | guzzle-promises +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46286424230) [2](https://github.com/orklah/psalm/actions/runs/46291121051) |
| [#13297](https://github.com/vimeo/psalm/pull/13297) | 2026-11-05 | Evaluate the keys of array items passed by reference once | +0.0 % | +0.2 % | wordpress +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46255938852) [2](https://github.com/orklah/psalm/actions/runs/46317438919) |
| [#13170](https://github.com/vimeo/psalm/pull/13170) | 2026-11-08 | fix(docblock): check the classes of @global types | +0.0 % | +0.2 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46278463464) |
| [#14172](https://github.com/vimeo/psalm/pull/14172) | 2026-11-18 | Make what symfony/yaml parses with PARSE_OBJECT an unserialize sink | +0.0 % | +0.4 % | tempest +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46243995946) |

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
| [`8243909baa`](https://github.com/vimeo/psalm/commit/8243909baa04e9a3fd641bdb8f26295bf4c71871) | 2026-11-26 | Fix: a stub's `@return` loses to the original method's `@return $this… | -0.0 % | -0.6 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46305569031) |
| [#13755](https://github.com/vimeo/psalm/pull/13755) | 2026-11-14 | Let stubs refine property types listed in PropertyMap | -0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46313579854) |
| [#15455](https://github.com/vimeo/psalm/pull/15455) | 2026-11-29 | Require psalm/psalm-plugin-api 0.5.4 | -0.0 % | -0.3 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46308648697) |
| [#15242](https://github.com/vimeo/psalm/pull/15242) | 2026-11-29 | perf(language-server): read a message body at once instead of byte by… | -0.0 % | -0.0 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46261233322) [2](https://github.com/orklah/psalm/actions/runs/46291679376) |
| [#15081](https://github.com/vimeo/psalm/pull/15081) | 2026-11-26 | Report always-exiting functions with a native return type on PHP 8.1 | -0.0 % | -0.1 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46244479593) |
| [#14387](https://github.com/vimeo/psalm/pull/14387) | 2026-11-20 | Stop looking for by-reference closures inside the arrays and objects … | -0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46252837242) |
| [`56ae7b1079`](https://github.com/vimeo/psalm/commit/56ae7b107913d18925fa0ed7b30b6d1fdbd233cf) | 2026-11-26 | Check PSR-4 for test classes in CI and fix the 21 that fail it (#1476… | -0.0 % | -0.2 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46235328320) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14167](https://github.com/vimeo/psalm/pull/14167) | 2026-11-19 | Forget the memoized results of the methods of an object when one of i… | +0.0 % | +1.2 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46315125456) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#13191](https://github.com/vimeo/psalm/pull/13191) | 2026-11-14 | fix(call): do not crash on a method call on a variable typed with an … | +0.0 % | +0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46282050227) |
| [#14307](https://github.com/vimeo/psalm/pull/14307) | 2026-11-20 | Share the integer comparison narrowing of the two simple reconcilers | -0.0 % | +0.5 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46234896830) |
| [#13665](https://github.com/vimeo/psalm/pull/13665) | 2026-11-13 | Honour FORCE_COLOR and share color detection across CLIs | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46275934768) |
| [#14824](https://github.com/vimeo/psalm/pull/14824) | 2026-11-24 | Report MixedArrayAccess when a non-empty offset check is stored in a … | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46222439503) |
| [#13180](https://github.com/vimeo/psalm/pull/13180) | 2026-11-15 | fix(arrays): report an offset that can't be an array key when assigni… | +0.0 % | +0.5 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46259791211) |
| [#15184](https://github.com/vimeo/psalm/pull/15184) | 2026-11-27 | fix(array): an offset write keeps the values of the other keys possib… | +0.0 % | +0.5 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279427027) |
| [#14321](https://github.com/vimeo/psalm/pull/14321) | 2026-11-22 | fix(stubs): strtolower and mb_strtolower of string literals are the l… | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46228121305) |
| [#14649](https://github.com/vimeo/psalm/pull/14649) | 2026-11-23 | fix(config): the schema allows naming the class or property of Missin… | +0.0 % | +0.5 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46316377358) |
| [#14194](https://github.com/vimeo/psalm/pull/14194) | 2026-11-19 | Keep the arrays holding an item bound by reference in sync | +0.1 % | +0.5 % | wordpress +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301888909) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-29 22:33:33 | step (inside an unexplained span) | [`441b24cc5c`](https://github.com/vimeo/psalm/commit/441b24cc5cafb217d24faa49653b34d2f42b47e6) → [`c1dbcaa8b6`](https://github.com/vimeo/psalm/commit/c1dbcaa8b6aca41fe31644f878579638137d4e94) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46317854434) |
| 2026-11-29 22:27:07 | control (repeat a measured step) | [`acecdbfcce`](https://github.com/vimeo/psalm/commit/acecdbfccef8b9ec3aad32e2e680ec8de0823bd3) → [`132cc6239f`](https://github.com/vimeo/psalm/commit/132cc6239fa065db6ae4c0c1edf94c4fe6f5ae7d) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46317438919) |
| 2026-11-29 22:22:34 | step (inside an unexplained span) | [`c658cb7432`](https://github.com/vimeo/psalm/commit/c658cb74325c72ea2abebfbf1551b402839b644b) → [`d065ecaeee`](https://github.com/vimeo/psalm/commit/d065ecaeee89d403ce6bee643668d5c10c1b70b3) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46316874943) |
| 2026-11-29 22:16:33 | step (random unmeasured step) | [`7cbbdf6798`](https://github.com/vimeo/psalm/commit/7cbbdf6798d37b97f0b5d36c223d5700859c5573) → [`1301808dcd`](https://github.com/vimeo/psalm/commit/1301808dcd98461c68ea6468b454e68d3ec6731b) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46316377358) |
| 2026-11-29 22:11:24 | step (inside an unexplained span) | [`baeaa9c706`](https://github.com/vimeo/psalm/commit/baeaa9c706ec274d1f008bdd083978d90d920409) → [`8cc234628b`](https://github.com/vimeo/psalm/commit/8cc234628b340e2acf0bad250d955981e5d98424) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46315751015) |
| 2026-11-29 22:05:05 | step (inside an unexplained span) | [`39a3acd8b9`](https://github.com/vimeo/psalm/commit/39a3acd8b9bba0a791b1dc4f31d1534e5dbd6903) → [`2c700dad1b`](https://github.com/vimeo/psalm/commit/2c700dad1bbec64bf025fe5d93fc39372e1d15ce) | +0.0 % | +1.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46315125456) |
| 2026-11-29 21:58:39 | step (inside an unexplained span) | [`694d61e659`](https://github.com/vimeo/psalm/commit/694d61e6590768b0d6d7cd1d46e56b621a21fee3) → [`85b4624c53`](https://github.com/vimeo/psalm/commit/85b4624c53c18fb426ecd78e75fd89d7edb24bd2) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46314573603) |
| 2026-11-29 21:52:29 | step (random unmeasured step) | [`8e051b429d`](https://github.com/vimeo/psalm/commit/8e051b429d52973bdb58a9ddc63ab0b615b970b0) → [`c1221dedab`](https://github.com/vimeo/psalm/commit/c1221dedabb18168825fd6058d26688b4d2a0afa) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46314048420) |
| 2026-11-29 21:46:48 | step (random unmeasured step) | [`96ac8e649c`](https://github.com/vimeo/psalm/commit/96ac8e649cd99da45ed06c860d06b7be5acc2a27) → [`dad9fdb801`](https://github.com/vimeo/psalm/commit/dad9fdb801885e30fc1413641e298e768afe6a92) | -0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46313579854) |
| 2026-11-29 21:41:45 | step (random unmeasured step) | [`1141bf995e`](https://github.com/vimeo/psalm/commit/1141bf995e49eb967619f8bd539939530c493312) → [`27f66558fb`](https://github.com/vimeo/psalm/commit/27f66558fbc4c5c9309ec9b1d487fb36fc4a64bf) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46313010889) |
| 2026-11-29 21:35:35 | span (32 steps) | [`4c4e41bbab`](https://github.com/vimeo/psalm/commit/4c4e41bbabe3b9936f36b754e70f4846720e7ef7) → [`56df982306`](https://github.com/vimeo/psalm/commit/56df982306138c4faee63ef656a1efab08ea9472) | +0.0 % | +0.6 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46312432052) |
| 2026-11-29 21:29:33 | step (inside an unexplained span) | [`44d5ee6478`](https://github.com/vimeo/psalm/commit/44d5ee64780da9ebdff3014cf8487f9355f0d2ab) → [`980584f505`](https://github.com/vimeo/psalm/commit/980584f505334983638d1d369ed035bbd7a99d88) | -0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46312023625) |
| 2026-11-29 21:24:57 | span (16 steps) | [`ad5cc9153f`](https://github.com/vimeo/psalm/commit/ad5cc9153f7d1df00b133dec2c9a92984a5b439a) → [`2b8aa5e5f8`](https://github.com/vimeo/psalm/commit/2b8aa5e5f8503decadea478c41af511e35b97718) | -0.1 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46311538691) |
| 2026-11-29 21:19:53 | step (inside an unexplained span) | [`c16fd5c823`](https://github.com/vimeo/psalm/commit/c16fd5c82370c77bfe9e5c946e5e8adb6f80ca6c) → [`ab464e6760`](https://github.com/vimeo/psalm/commit/ab464e6760effac33fe8b640e3a0f44f2bed41e1) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46310942799) |
| 2026-11-29 21:13:32 | step (random unmeasured step) | [`ce3de35533`](https://github.com/vimeo/psalm/commit/ce3de355330a2a28188936162ebc90ef2dd81ffc) → [`5d8aef1a2a`](https://github.com/vimeo/psalm/commit/5d8aef1a2ac72d9174b2ab7efa154f014d6e9fbe) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46310347533) |
| 2026-11-29 21:07:21 | step (inside an unexplained span) | [`a1533990a2`](https://github.com/vimeo/psalm/commit/a1533990a21ed03b2ca2b3882cc9f78484fc59e0) → [`19a19d8e07`](https://github.com/vimeo/psalm/commit/19a19d8e0756b5c216e5c40a73faf920c823ab6a) | -0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46309801645) |
| 2026-11-29 21:01:46 | step (new merge) | [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1) → [`e176f95ece`](https://github.com/vimeo/psalm/commit/e176f95ece2b0e6d47112a6b96cb582fd1c1c449) | -0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46309201051) |
| 2026-11-29 20:55:10 | step (new merge) | [`82aef43f7c`](https://github.com/vimeo/psalm/commit/82aef43f7c0142f094cf4caeb8105b0123f64a80) → [`8759576d30`](https://github.com/vimeo/psalm/commit/8759576d3068902973351d3c42b6790f54bdacc5) | -0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46308648697) |
| 2026-11-29 20:49:14 | step (new merge) | [`e176f95ece`](https://github.com/vimeo/psalm/commit/e176f95ece2b0e6d47112a6b96cb582fd1c1c449) → [`82aef43f7c`](https://github.com/vimeo/psalm/commit/82aef43f7c0142f094cf4caeb8105b0123f64a80) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46307805754) |
| 2026-11-29 20:40:12 | step (random unmeasured step) | [`36ef03bde1`](https://github.com/vimeo/psalm/commit/36ef03bde1d912a4e7aa57d1e2ab1d01a6259dc8) → [`6d7848b021`](https://github.com/vimeo/psalm/commit/6d7848b021226ac14897e6657aa85753a8014768) | +0.0 % | -0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46307142014) |

<!-- generated:end -->
