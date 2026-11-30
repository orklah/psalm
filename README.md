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

_Mis à jour le 2026-11-30 01:36 UTC — 271 mesures, 191/1388 étapes pertinentes mesurées (1450 étapes depuis `7.0.0`, jusqu’à [`a269933bc8`](https://github.com/vimeo/psalm/commit/a269933bc8bcd14d304a23c7ecb4a32efe8989c5))._

Bruit mesuré (A/A, 6 mesures) : écart-type 0.00 % en mémoire, 0.43 % en temps.

## Régressions confirmées

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures | Raisons |
|---|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) | mb:drupal |
| [#14311](https://github.com/vimeo/psalm/pull/14311) | 2026-11-24 | fix(cast): intval, floatval and doubleval report what the casts report | +0.0 % | +0.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46334713078) [2](https://github.com/orklah/psalm/actions/runs/46335365805) | crash:laravel, crash:symfony, crash:psl, crash:php-parser, crash:tempest, crash:drupal, crash:wordpress |

## À confirmer

Rien en attente.

## Courbes cumulées (étapes mesurées seulement)

Somme des effets des étapes mesurées, moyenne sur les projets (chaque projet pèse autant), en fin de journée.

```mermaid
xychart-beta
    title "Mémoire cumulée depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [0, 0, 0, 0.02, 0.05, 0.05, 0.1, 0.1, 0.1, 0.1, 0.1, -4.06, -3.99, -3.96, -3.93, -3.92, -3.9, -3.87, -3.82, -3.82, -3.82, -3.73, -3.69, -3.21, -3.17, -3.14, -3.14, -3.15]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [-0.07, -0.07, -0.07, 0.12, -0.63, -0.45, -1.39, -0.97, -0.97, -2.01, -2.01, 2.66, 1.43, 0.59, -1.11, -2.04, -2.83, -1.32, -1.21, 0.36, -1.94, -3.27, -1.64, -0.14, -1.01, -0.85, -1.77, -2.62]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +1.0 % | -23.6 % | 191 |
| doctrine-orm | `4487f85040` | -6.5 % | -16.5 % | 191 |
| drupal | `2d587c5351` | -4.0 % | -10.6 % | 189 |
| guzzle-promises | `094d0ec418` | +0.0 % | -4.0 % | 191 |
| laravel | `1449bf2410` | -2.9 % | -18.4 % | 189 |
| monolog | `d7059e4c69` | -3.9 % | -1.7 % | 191 |
| php-parser | `9e33da9553` | -2.8 % | +1.3 % | 189 |
| phpunit | `4821376960` | -3.5 % | +25.1 % | 191 |
| psl | `f537759b58` | -1.9 % | +12.4 % | 189 |
| symfony | `bf87b9fa8f` | -8.4 % | +7.8 % | 182 |
| tempest | `8fe1705c91` | -0.3 % | +1.4 % | 189 |
| webmozarts-assert | `8a163706bb` | +3.2 % | -9.3 % | 191 |
| wordpress | `97382397b2` | -10.5 % | +6.4 % | 189 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`ca4690d7b1`](https://github.com/vimeo/psalm/commit/ca4690d7b17c1c0615128076a03c720db3900cc9) → [`ee00cd0dbf`](https://github.com/vimeo/psalm/commit/ee00cd0dbf8a6a8c3efe255905dedea41c692822) | 8 | +0.0 % / +0.0 % | -0.6 % / -0.1 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46334306976) |
| [`2cdbeb0d89`](https://github.com/vimeo/psalm/commit/2cdbeb0d89db0620230647ac572843e8872f3376) → [`9d51050938`](https://github.com/vimeo/psalm/commit/9d51050938c73b2b85c423c733f8f7b195dd3619) | 64 | -3.7 % / +0.0 % | -3.7 % / +0.5 % | 48 | [run](https://github.com/orklah/psalm/actions/runs/46333236104) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`8759576d30`](https://github.com/vimeo/psalm/commit/8759576d3068902973351d3c42b6790f54bdacc5) | 1445 | -12.0 % / -3.1 % | +14.0 % / -1.4 % | 1197 | [run](https://github.com/orklah/psalm/actions/runs/46321146118) |
| [`4c4e41bbab`](https://github.com/vimeo/psalm/commit/4c4e41bbabe3b9936f36b754e70f4846720e7ef7) → [`56df982306`](https://github.com/vimeo/psalm/commit/56df982306138c4faee63ef656a1efab08ea9472) | 32 | +0.0 % / +0.0 % | +0.6 % / +1.1 % | 26 | [run](https://github.com/orklah/psalm/actions/runs/46312432052) |
| [`ad5cc9153f`](https://github.com/vimeo/psalm/commit/ad5cc9153f7d1df00b133dec2c9a92984a5b439a) → [`2b8aa5e5f8`](https://github.com/vimeo/psalm/commit/2b8aa5e5f8503decadea478c41af511e35b97718) | 16 | -0.1 % / +0.0 % | +0.4 % / +0.8 % | 14 | [run](https://github.com/orklah/psalm/actions/runs/46311538691) |
| [`2cdbeb0d89`](https://github.com/vimeo/psalm/commit/2cdbeb0d89db0620230647ac572843e8872f3376) → [`bd8d0f3436`](https://github.com/vimeo/psalm/commit/bd8d0f3436d9a6aad6f67e110a863c22696a6412) | 32 | +0.0 % / +0.0 % | -0.4 % / +0.2 % | 28 | [run](https://github.com/orklah/psalm/actions/runs/46306596983) |
| [`0db54a1e4f`](https://github.com/vimeo/psalm/commit/0db54a1e4f7b3772eb3862d460e4b78d0cafdf0a) → [`c51febc2e1`](https://github.com/vimeo/psalm/commit/c51febc2e1bac2dc41852369994a87e86878d854) | 64 | +0.5 % / +0.0 % | +0.6 % / -1.4 % | 58 | [run](https://github.com/orklah/psalm/actions/runs/46298677545) |
| [`f25564bc9a`](https://github.com/vimeo/psalm/commit/f25564bc9a5dcd8b5ad39856699956bbe663ef32) → [`b5ea40db59`](https://github.com/vimeo/psalm/commit/b5ea40db593f3acc7a4a20cc1a9bd338ce3bd405) | 32 | +0.0 % / +0.0 % | +1.4 % / +0.3 % | 31 | [run](https://github.com/orklah/psalm/actions/runs/46295345099) |
| [`893a7e4e6e`](https://github.com/vimeo/psalm/commit/893a7e4e6ee7e7becc8d0332e97742a516e33d12) → [`52e2ad04da`](https://github.com/vimeo/psalm/commit/52e2ad04da2d7e4f67ddeebc9280ad330473db49) | 8 | +0.0 % / +0.0 % | -0.5 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46288503161) |
| [`ea3311c81f`](https://github.com/vimeo/psalm/commit/ea3311c81f06ed392a961bed1f993c1b76f4c2fb) → [`d53f1ab4b0`](https://github.com/vimeo/psalm/commit/d53f1ab4b07fbbddc40f78c23b8b4e55e4ac3c7b) | 64 | +0.5 % / +0.1 % | +2.8 % / -0.8 % | 55 | [run](https://github.com/orklah/psalm/actions/runs/46284027733) |
| [`e808b65039`](https://github.com/vimeo/psalm/commit/e808b6503939450c0fe304483a57dfb7f6f308d9) → [`58c5732f3c`](https://github.com/vimeo/psalm/commit/58c5732f3c620aa5f496ee5cd486fd19e6294417) | 8 | -0.0 % / +0.0 % | -0.3 % / +0.4 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46280406776) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`f122213b0d`](https://github.com/vimeo/psalm/commit/f122213b0d88408dec37d084afa477ee00ad6da1) | 1442 | -12.0 % / -3.1 % | +15.7 % / -1.4 % | 1197 | [run](https://github.com/orklah/psalm/actions/runs/46277459224) |
| [`61aadf76ce`](https://github.com/vimeo/psalm/commit/61aadf76ce05b343a8b297ec4e066ae3e64e926d) → [`8cf98b0be6`](https://github.com/vimeo/psalm/commit/8cf98b0be6a3948c5d4b90e3debe06ad055b7d37) | 8 | +0.1 % / +0.0 % | -3.1 % / -3.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46262195992) |
| [`41ce4c3228`](https://github.com/vimeo/psalm/commit/41ce4c322864fb63239c6f26b3453ce6078bc491) → [`c7469147cd`](https://github.com/vimeo/psalm/commit/c7469147cde83f3e5b641c0b2d3fd9ff3379750f) | 8 | +0.0 % / -0.0 % | +0.3 % / -0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46258939521) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`7457201d76`](https://github.com/vimeo/psalm/commit/7457201d769adaf7a25b1c05f7d03b9ee81ec72d) | 1436 | -12.0 % / -3.1 % | +15.7 % / -0.6 % | 1197 | [run](https://github.com/orklah/psalm/actions/runs/46257237326) |
| [`198999694c`](https://github.com/vimeo/psalm/commit/198999694cbb3774b596f19ef086a6c5ba21204d) → [`28e192b26e`](https://github.com/vimeo/psalm/commit/28e192b26ea3620aafee66f4b14b93128b90cde7) | 32 | +0.0 % / +0.0 % | -0.1 % / +0.9 % | 27 | [run](https://github.com/orklah/psalm/actions/runs/46250650297) |
| [`6555a6a331`](https://github.com/vimeo/psalm/commit/6555a6a331ddc1906a800d276b9732e8c2df0c90) → [`baa421cd0e`](https://github.com/vimeo/psalm/commit/baa421cd0eb6cbc168d3b9bec886a2aa87f4681d) | 64 | +0.2 % / +0.0 % | +1.1 % / -0.9 % | 54 | [run](https://github.com/orklah/psalm/actions/runs/46248541157) |
| [`94a53f5543`](https://github.com/vimeo/psalm/commit/94a53f55433378106c090cbe301e888e5e0e2840) → [`c658cb7432`](https://github.com/vimeo/psalm/commit/c658cb74325c72ea2abebfbf1551b402839b644b) | 64 | +0.2 % / +0.0 % | +2.4 % / -1.7 % | 58 | [run](https://github.com/orklah/psalm/actions/runs/46247599275) |
| [`9a12d1bbf5`](https://github.com/vimeo/psalm/commit/9a12d1bbf500e895699356436ef8ce830a753600) → [`7fadab3658`](https://github.com/vimeo/psalm/commit/7fadab365859ca4de9cba30e13d241736f6b88e4) | 32 | +0.0 % / +0.0 % | -0.1 % / -0.5 % | 27 | [run](https://github.com/orklah/psalm/actions/runs/46246692501) |
| [`643ffb9ec3`](https://github.com/vimeo/psalm/commit/643ffb9ec38667e2c308f992cac0d987371d1e10) → [`efe1ea9f2d`](https://github.com/vimeo/psalm/commit/efe1ea9f2d4c18225502230cd2ed43499df64b67) | 16 | +0.2 % / -0.0 % | -0.5 % / -0.7 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46246200249) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14234](https://github.com/vimeo/psalm/pull/14234) | 2026-11-23 | Report the functions and classes of extensions composer.json doesn't … | +0.1 % | +0.2 % | amphp-amp +0.8 % | [1](https://github.com/orklah/psalm/actions/runs/46290536781) |
| [#14194](https://github.com/vimeo/psalm/pull/14194) | 2026-11-19 | Keep the arrays holding an item bound by reference in sync | +0.1 % | +0.5 % | wordpress +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301888909) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |
| [`e765869f71`](https://github.com/vimeo/psalm/commit/e765869f71f6874c51aa7c8f77c797dfc8632602) | 2026-11-25 | Merge remote-tracking branch 'origin/6.x' | +0.1 % | +0.1 % | guzzle-promises +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46303467819) |
| [#15129](https://github.com/vimeo/psalm/pull/15129) | 2026-11-26 | Keep the taints of a value narrowed to a union with a scalar part | +0.0 % | -0.3 % | symfony +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46299178985) |
| [#12753](https://github.com/vimeo/psalm/pull/12753) | 2026-11-08 | parent::/self::/static:: calls of a method returning $this return $th… | +0.0 % | +0.0 % | phpunit +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46331518305) |
| [#14283](https://github.com/vimeo/psalm/pull/14283) | 2026-11-20 | Keep references bound in a loop or branch after it | +0.0 % | -0.3 % | drupal +0.6 % | [1](https://github.com/orklah/psalm/actions/runs/46292177000) |
| [#13911](https://github.com/vimeo/psalm/pull/13911) | 2026-11-16 | Analyse property hook bodies | +0.0 % | -0.6 % | tempest +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46253307713) |
| [#13309](https://github.com/vimeo/psalm/pull/13309) | 2026-11-06 | Add zstd cache compression with a dictionary for the consolidated cac… | +0.0 % | -0.5 % | webmozarts-assert +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46327341300) |
| [#14521](https://github.com/vimeo/psalm/pull/14521) | 2026-11-24 | fix(stubs): urlencode() and rawurlencode() of a non-empty-string are … | +0.0 % | -0.3 % | guzzle-promises +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46313010889) |
| [#15156](https://github.com/vimeo/psalm/pull/15156) | 2026-11-27 | feat(types): keep a union of sealed array shapes apart | +0.0 % | +0.5 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301239398) |
| [#12714](https://github.com/vimeo/psalm/pull/12714) | 2026-11-15 | Infer templates when invoking generic first-class callables | +0.0 % | -0.1 % | php-parser +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46256371518) |
| [#14156](https://github.com/vimeo/psalm/pull/14156) | 2026-11-18 | Report the CWE weaknesses of issues, and use the issue type as the SA… | +0.0 % | -0.4 % | guzzle-promises +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46286424230) [2](https://github.com/orklah/psalm/actions/runs/46291121051) |
| [#13297](https://github.com/vimeo/psalm/pull/13297) | 2026-11-05 | Evaluate the keys of array items passed by reference once | +0.0 % | +0.2 % | wordpress +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46255938852) [2](https://github.com/orklah/psalm/actions/runs/46317438919) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [#13651](https://github.com/vimeo/psalm/pull/13651) | 2026-11-19 | Report a sink of a variadic parameter once for an argument after its … | -0.1 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46329465177) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15215](https://github.com/vimeo/psalm/pull/15215) | 2026-11-27 | Keep static intersections bound to their receiver | -0.0 % | -1.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46296378681) |
| [#15424](https://github.com/vimeo/psalm/pull/15424) | 2026-11-29 | fix(reconciler): an optional object shape property may stay unset aft… | -0.0 % | -0.4 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46324404102) |
| [#14593](https://github.com/vimeo/psalm/pull/14593) | 2026-11-24 | fix(constants): a class constant fetched on a variable of several cla… | -0.0 % | -0.5 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46255370560) |
| [#13435](https://github.com/vimeo/psalm/pull/13435) | 2026-11-20 | fix(call): the out type of a by-ref param reads the templates bound b… | -0.0 % | -0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46325466865) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | -0.0 % | -0.2 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198778455) |
| [#15436](https://github.com/vimeo/psalm/pull/15436) | 2026-11-29 | fix(arrays): a write to an array shape in a union with an object upda… | -0.0 % | -0.3 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46323466143) |
| [#14143](https://github.com/vimeo/psalm/pull/14143) | 2026-11-18 | Remove code for PHP versions Psalm no longer runs on | -0.0 % | -0.6 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46318461216) |
| [#14981](https://github.com/vimeo/psalm/pull/14981) | 2026-11-25 | Resolve type variables where class templates are read | -0.0 % | -0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46283509332) |
| [`8243909baa`](https://github.com/vimeo/psalm/commit/8243909baa04e9a3fd641bdb8f26295bf4c71871) | 2026-11-26 | Fix: a stub's `@return` loses to the original method's `@return $this… | -0.0 % | -0.6 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46305569031) |
| [#13755](https://github.com/vimeo/psalm/pull/13755) | 2026-11-14 | Let stubs refine property types listed in PropertyMap | -0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46313579854) |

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
| 2026-11-30 01:36:49 | confirm (confirm crash:laravel, crash:symfony, crash:psl, crash:php-parser, crash:tempest, crash:drupal, crash:wordpress) | [`3e18fa0e43`](https://github.com/vimeo/psalm/commit/3e18fa0e43480ec19213d4161fdf435bd6395fe1) → [`47d0039173`](https://github.com/vimeo/psalm/commit/47d003917382b7d14c80921d4a70e3a1a2c68c28) | +0.0 % | +0.3 % | fail | [run](https://github.com/orklah/psalm/actions/runs/46335365805) |
| 2026-11-30 01:31:11 | step (inside an unexplained span) | [`3e18fa0e43`](https://github.com/vimeo/psalm/commit/3e18fa0e43480ec19213d4161fdf435bd6395fe1) → [`47d0039173`](https://github.com/vimeo/psalm/commit/47d003917382b7d14c80921d4a70e3a1a2c68c28) | +0.0 % | +0.3 % | fail | [run](https://github.com/orklah/psalm/actions/runs/46334713078) |
| 2026-11-30 01:24:36 | span (8 steps) | [`ca4690d7b1`](https://github.com/vimeo/psalm/commit/ca4690d7b17c1c0615128076a03c720db3900cc9) → [`ee00cd0dbf`](https://github.com/vimeo/psalm/commit/ee00cd0dbf8a6a8c3efe255905dedea41c692822) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46334306976) |
| 2026-11-30 01:20:31 | span (64 steps) | [`2cdbeb0d89`](https://github.com/vimeo/psalm/commit/2cdbeb0d89db0620230647ac572843e8872f3376) → [`9d51050938`](https://github.com/vimeo/psalm/commit/9d51050938c73b2b85c423c733f8f7b195dd3619) | -3.7 % | -3.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46333236104) |
| 2026-11-30 01:10:07 | step (random unmeasured step) | [`cf50fb511e`](https://github.com/vimeo/psalm/commit/cf50fb511e7ce116a710c4b8b06fd8a8b147b6b3) → [`f9b718aa0d`](https://github.com/vimeo/psalm/commit/f9b718aa0da7c3b9de4ecba533994ae0c7ac1ee0) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46332639627) |
| 2026-11-30 01:04:15 | step (random unmeasured step) | [`8cf2ad2ffb`](https://github.com/vimeo/psalm/commit/8cf2ad2ffbbc6d9f2e16e456777ecd6eb8f3a3dc) → [`ffbeec6216`](https://github.com/vimeo/psalm/commit/ffbeec6216fd1a1a9d4fc4ff37d0392e9dad410f) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46332036048) |
| 2026-11-30 00:58:10 | step (random unmeasured step) | [`2b19df0dd3`](https://github.com/vimeo/psalm/commit/2b19df0dd3f288a93f8fcd631ce293220fff43d5) → [`b980ebb3e0`](https://github.com/vimeo/psalm/commit/b980ebb3e05c37387890952d137dc1912867caa8) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46331518305) |
| 2026-11-30 00:52:51 | step (random unmeasured step) | [`e7971ec042`](https://github.com/vimeo/psalm/commit/e7971ec042546933e7175412b3cbd544379361c8) → [`3e9db5b0f6`](https://github.com/vimeo/psalm/commit/3e9db5b0f6c8eaa556da31c335eff5063b18e8fe) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46331083802) |
| 2026-11-30 00:48:18 | step (inside an unexplained span) | [`98a2dca158`](https://github.com/vimeo/psalm/commit/98a2dca1586fde15b7b7c53a7c3257eb8ce52265) → [`8c0cfbcafe`](https://github.com/vimeo/psalm/commit/8c0cfbcafea1e0de89f3face1e838ebdb2b5b0f5) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46330551955) |
| 2026-11-30 00:42:54 | step (random unmeasured step) | [`4b40cd14b5`](https://github.com/vimeo/psalm/commit/4b40cd14b58993d88cd8bad7f339439b415c968d) → [`0510f1ef28`](https://github.com/vimeo/psalm/commit/0510f1ef283a84de60fdf8a5dbcc677a7f848923) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46329987391) |
| 2026-11-30 00:37:16 | step (inside an unexplained span) | [`dbedb555da`](https://github.com/vimeo/psalm/commit/dbedb555dadab61a33992b89a1e3eb265104af1d) → [`b6bfb99c23`](https://github.com/vimeo/psalm/commit/b6bfb99c23f606df9c3b9d8b90cb3394d77a957f) | -0.1 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46329465177) |
| 2026-11-30 00:31:59 | aa (same commit on both sides (noise)) | [`a59ec5263a`](https://github.com/vimeo/psalm/commit/a59ec5263af84d1f8c0b997910aadc2b3296d918) → [`a59ec5263a`](https://github.com/vimeo/psalm/commit/a59ec5263af84d1f8c0b997910aadc2b3296d918) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46328901478) |
| 2026-11-30 00:26:21 | step (inside an unexplained span) | [`27a59df3eb`](https://github.com/vimeo/psalm/commit/27a59df3ebf21fff9425c4d4c5ed168e93cb90d6) → [`0eab7bb5c9`](https://github.com/vimeo/psalm/commit/0eab7bb5c9639e0fd0553d96b1ff1f934a91aa0e) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46328351074) |
| 2026-11-30 00:20:52 | step (inside an unexplained span) | [`c348163cf0`](https://github.com/vimeo/psalm/commit/c348163cf0805a4059aada068c8406a932f87bd9) → [`9ccbcc8bf2`](https://github.com/vimeo/psalm/commit/9ccbcc8bf23b97d5ffa169f54b9a075f9c6c6923) | -0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46327872068) |
| 2026-11-30 00:16:07 | step (inside an unexplained span) | [`fa5b1f6e66`](https://github.com/vimeo/psalm/commit/fa5b1f6e665cb743838ffd865b8fc96207f9409f) → [`14b5c14fe1`](https://github.com/vimeo/psalm/commit/14b5c14fe10b8a3e7dabd1cbab7c6ceb2dfd145a) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46327341300) |
| 2026-11-30 00:10:47 | step (inside an unexplained span) | [`449c4383fa`](https://github.com/vimeo/psalm/commit/449c4383fa9beed358561225dda5dad0ccfdf71a) → [`e9d3ee63eb`](https://github.com/vimeo/psalm/commit/e9d3ee63eb00bb77a7fc31269badb579dfe30666) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46326789628) |
| 2026-11-30 00:05:13 | step (random unmeasured step) | [`e204a63b93`](https://github.com/vimeo/psalm/commit/e204a63b93ef13af20bdf5f03cab7d25482da35e) → [`fcefa1a92b`](https://github.com/vimeo/psalm/commit/fcefa1a92b763d6fdbb09b2280a792d7c0c02c71) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46326348983) |
| 2026-11-30 00:00:35 | step (inside an unexplained span) | [`2c95ed4e5a`](https://github.com/vimeo/psalm/commit/2c95ed4e5a4a07ce816583719c91904dd1baaa71) → [`dccf2a3516`](https://github.com/vimeo/psalm/commit/dccf2a35168a3aab4d0c4b335509122cd92c79da) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46326005609) |
| 2026-11-29 23:56:36 | step (inside an unexplained span) | [`b52cf093f7`](https://github.com/vimeo/psalm/commit/b52cf093f739defcb785393633f3b1c855ddc619) → [`0beb145e35`](https://github.com/vimeo/psalm/commit/0beb145e35a6a81fa208c02ee1f6735efef45eaf) | -0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46325466865) |
| 2026-11-29 23:50:24 | step (inside an unexplained span) | [`02d319bba4`](https://github.com/vimeo/psalm/commit/02d319bba45749bcb83acb74b186c27bb48263f3) → [`0ce04db647`](https://github.com/vimeo/psalm/commit/0ce04db647d685e1c6287e877a605c71ef1a94a4) | +0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46324976319) |

<!-- generated:end -->
