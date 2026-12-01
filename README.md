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

_Mis à jour le 2026-12-01 03:34 UTC — 533 mesures, 392/1426 étapes pertinentes mesurées (1489 étapes depuis `7.0.0`, jusqu’à [`b4f69099f1`](https://github.com/vimeo/psalm/commit/b4f69099f186586abd8478e6ab04284b8d611748))._

Bruit mesuré (A/A, 11 mesures) : écart-type 0.00 % en mémoire, 0.40 % en temps.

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
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30"]
    y-axis "%"
    line [0, 0.01, 0.01, 0.02, 0.05, 0.19, 0.29, 0.29, 0.29, 0.31, 0.31, -3.86, -3.75, -3.75, -3.7, -3.68, -3.54, -3.33, -3.19, -3.19, -3.06, -2.59, -2.55, -2.04, -2, -1.88, -1.86, -1.86, -1.75]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30"]
    y-axis "%"
    line [0.01, 0.24, -0.17, 0.64, -0.11, -0.06, -3.6, -4.08, -3.56, -5.02, -5.96, -2.3, -4.33, -4.51, -6.41, -6.49, -7.72, -5.52, -4.02, -3.56, -4, -4.11, -1.15, -0.9, -2.66, -1.99, -2.41, -3.34, -4.69]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +3.7 % | -40.0 % | 392 |
| doctrine-orm | `4487f85040` | -6.1 % | -0.4 % | 392 |
| drupal | `2d587c5351` | -3.4 % | -7.0 % | 390 |
| guzzle-promises | `094d0ec418` | +2.3 % | -1.3 % | 392 |
| laravel | `1449bf2410` | -0.2 % | -39.4 % | 390 |
| monolog | `d7059e4c69` | -3.2 % | +14.6 % | 392 |
| php-parser | `9e33da9553` | -1.7 % | +4.6 % | 390 |
| phpunit | `4821376960` | -3.2 % | +27.6 % | 392 |
| psl | `f537759b58` | -1.6 % | +8.1 % | 390 |
| symfony | `bf87b9fa8f` | -6.6 % | +0.8 % | 383 |
| tempest | `8fe1705c91` | +0.5 % | -0.9 % | 390 |
| webmozarts-assert | `8a163706bb` | +5.6 % | -44.4 % | 392 |
| wordpress | `97382397b2` | -8.3 % | +63.4 % | 390 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`434758f983`](https://github.com/vimeo/psalm/commit/434758f9832adbf267452c3b95c8a2e3536da0b7) → [`8b0c12394e`](https://github.com/vimeo/psalm/commit/8b0c12394e588fc73748234b6802049fa2ba0500) | 8 | +0.0 % / +0.0 % | +0.0 % / -1.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46568132104) |
| [`637a960b6f`](https://github.com/vimeo/psalm/commit/637a960b6f08faa5c3dd1fa23162e00fc4a1093c) → [`cb5f90344e`](https://github.com/vimeo/psalm/commit/cb5f90344ebe258e003a3b9ec9d2ae2a4f838d5b) | 8 | -0.0 % / -0.0 % | -0.0 % / -0.2 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46558707244) |
| [`c7971d9557`](https://github.com/vimeo/psalm/commit/c7971d9557583a004255053c66acac419d5f5370) → [`8d3ca2036c`](https://github.com/vimeo/psalm/commit/8d3ca2036ca89ee271e1fd288e34a8f9d1c038ae) | 32 | +0.1 % / -0.0 % | +1.1 % / -0.1 % | 25 | [run](https://github.com/orklah/psalm/actions/runs/46555147006) |
| [`81acf71bc7`](https://github.com/vimeo/psalm/commit/81acf71bc7acf653585a288137b69505548cc9c9) → [`472dc11acf`](https://github.com/vimeo/psalm/commit/472dc11acf181497607d1b7ea55cabf0d6d7dc5d) | 16 | -3.1 % / +0.0 % | -1.8 % / -0.5 % | 11 | [run](https://github.com/orklah/psalm/actions/runs/46553723819) |
| [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7ca2302935`](https://github.com/vimeo/psalm/commit/7ca230293577ed0dc76c239688b3e912608464a9) | 16 | +0.0 % / +0.0 % | -0.7 % / -0.8 % | 10 | [run](https://github.com/orklah/psalm/actions/runs/46538481515) |
| [`6b38ec2c65`](https://github.com/vimeo/psalm/commit/6b38ec2c653d4cb6b19e36e69a21b1256080cf7c) → [`27a59df3eb`](https://github.com/vimeo/psalm/commit/27a59df3ebf21fff9425c4d4c5ed168e93cb90d6) | 64 | +0.1 % / +0.0 % | +0.8 % / -0.3 % | 55 | [run](https://github.com/orklah/psalm/actions/runs/46536810282) |
| [`d4779facdd`](https://github.com/vimeo/psalm/commit/d4779facddcfec9d35746a465bf38a8792f09f04) → [`58aa90687e`](https://github.com/vimeo/psalm/commit/58aa90687e0b53120f5ff88aedd5afa9d640f6bb) | 8 | +0.0 % / -0.0 % | -0.3 % / +0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46521061042) |
| [`014b81bdf8`](https://github.com/vimeo/psalm/commit/014b81bdf85be92330da6ac1617af10d00669639) → [`b342ca87f9`](https://github.com/vimeo/psalm/commit/b342ca87f9f40b5fda23f35290f55a1a113e4068) | 8 | +0.0 % / +0.0 % | -0.8 % / -0.1 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46520246595) |
| [`fce0108542`](https://github.com/vimeo/psalm/commit/fce01085428c460f336521acd37711362a79c8e3) → [`32b410c2e6`](https://github.com/vimeo/psalm/commit/32b410c2e60dbb565dc523c829f2f66293bda6f0) | 32 | +0.1 % / +0.0 % | +0.3 % / +0.2 % | 26 | [run](https://github.com/orklah/psalm/actions/runs/46519316659) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`be91d660c7`](https://github.com/vimeo/psalm/commit/be91d660c7a8ac29636d493b3ea5480b1c67e9ca) | 1471 | -12.0 % / -1.8 % | +14.8 % / -5.2 % | 1034 | [run](https://github.com/orklah/psalm/actions/runs/46503056223) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`6352f8ca3d`](https://github.com/vimeo/psalm/commit/6352f8ca3d815176abbc7f8c56fe12dbd6a47bae) | 1468 | -12.0 % / -1.8 % | +15.5 % / -5.1 % | 1034 | [run](https://github.com/orklah/psalm/actions/runs/46489487472) |
| [`e2603ed227`](https://github.com/vimeo/psalm/commit/e2603ed227219ce05a855c306a495c9b2518c0a2) → [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) | 64 | +0.1 % / +0.1 % | -0.8 % / -1.5 % | 45 | [run](https://github.com/orklah/psalm/actions/runs/46476317796) |
| [`2da2040e23`](https://github.com/vimeo/psalm/commit/2da2040e23d8b54e61be22618bd53517b6bd43df) → [`472dc11acf`](https://github.com/vimeo/psalm/commit/472dc11acf181497607d1b7ea55cabf0d6d7dc5d) | 8 | -0.0 % / +0.0 % | -0.1 % / +0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46475401645) |
| [`708bf98874`](https://github.com/vimeo/psalm/commit/708bf98874d359acbdcedb84f8624e9ec215867d) → [`1be6e367ba`](https://github.com/vimeo/psalm/commit/1be6e367ba239389b5b7f2dab0e41f4142d3323e) | 32 | +0.0 % / +0.0 % | +0.2 % / +2.2 % | 21 | [run](https://github.com/orklah/psalm/actions/runs/46472170806) |
| [`cad5c51fa0`](https://github.com/vimeo/psalm/commit/cad5c51fa0342a3cab322c1697c89f1561de0afb) → [`9fff9a5170`](https://github.com/vimeo/psalm/commit/9fff9a51700565bacdcb3a2fb381116740f53149) | 64 | -1.1 % / +0.0 % | +0.9 % / +1.4 % | 40 | [run](https://github.com/orklah/psalm/actions/runs/46467300642) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`ab8c4e5092`](https://github.com/vimeo/psalm/commit/ab8c4e50925ac6098a5bd4079b0d10d5b54b651d) | 1467 | -12.0 % / -1.8 % | +16.3 % / -4.9 % | 1034 | [run](https://github.com/orklah/psalm/actions/runs/46461045167) |
| [`f4d20eb3cd`](https://github.com/vimeo/psalm/commit/f4d20eb3cd50eaac079ba92ffd5c119bceca335f) → [`6ac6a2ac55`](https://github.com/vimeo/psalm/commit/6ac6a2ac55703efe180026d470a942a4d422caf9) | 32 | +0.1 % / +0.0 % | +1.2 % / -1.6 % | 25 | [run](https://github.com/orklah/psalm/actions/runs/46450723782) |
| [`552ec0d66a`](https://github.com/vimeo/psalm/commit/552ec0d66a2bf3083e93f1b14ce243ec47cd0a35) → [`c2ce1af8db`](https://github.com/vimeo/psalm/commit/c2ce1af8db6d73cf8b11bc2d05ec0d85b9e5de2a) | 8 | +0.0 % / -0.0 % | -0.1 % / +0.1 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46414739081) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`57b980e3d9`](https://github.com/vimeo/psalm/commit/57b980e3d9fa2266bc0848db1c6543a13a1c8b0c) | 1458 | -12.0 % / -1.9 % | +13.3 % / -5.5 % | 1034 | [run](https://github.com/orklah/psalm/actions/runs/46410626062) |
| [`d587ee474c`](https://github.com/vimeo/psalm/commit/d587ee474cc48d76e2ca595fadc963cb0f84a604) → [`feca249d5d`](https://github.com/vimeo/psalm/commit/feca249d5d1da4000b7cdfce2500737f4c9eecb8) | 16 | +0.0 % / +0.0 % | -0.0 % / +0.0 % | 11 | [run](https://github.com/orklah/psalm/actions/runs/46409276848) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#14177](https://github.com/vimeo/psalm/pull/14177) | 2026-11-19 | Read a dynamic property as what the object holds under its name | +0.1 % | +0.4 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46349024820) |
| [#12921](https://github.com/vimeo/psalm/pull/12921) | 2026-11-07 | feat(stubs): substr of a non-empty-string from its start is non-empty | +0.1 % | +0.1 % | wordpress +1.5 % | [1](https://github.com/orklah/psalm/actions/runs/46563611884) |
| [#14598](https://github.com/vimeo/psalm/pull/14598) | 2026-11-22 | ⭐️ Support star projection `*` in generic type arguments | +0.1 % | +0.8 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46557948360) |
| [#13112](https://github.com/vimeo/psalm/pull/13112) | 2026-11-18 | fix(taint): link the arguments after the first one a variadic collect… | +0.1 % | -0.1 % | drupal +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46367331492) |
| [#15035](https://github.com/vimeo/psalm/pull/15035) | 2026-11-30 | fix(taint): an unpacked array of unknown shape keeps its taint in the… | +0.1 % | -0.5 % | symfony +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46513268023) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14234](https://github.com/vimeo/psalm/pull/14234) | 2026-11-23 | Report the functions and classes of extensions composer.json doesn't … | +0.1 % | +0.2 % | amphp-amp +0.8 % | [1](https://github.com/orklah/psalm/actions/runs/46290536781) |
| [#14194](https://github.com/vimeo/psalm/pull/14194) | 2026-11-19 | Keep the arrays holding an item bound by reference in sync | +0.1 % | +0.5 % | wordpress +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46301888909) |
| [#13746](https://github.com/vimeo/psalm/pull/13746) | 2026-11-14 | Inherit the parent's @var type for a redeclared property without one | +0.1 % | -1.4 % | webmozarts-assert +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46252028674) |
| [#15046](https://github.com/vimeo/psalm/pull/15046) | 2026-11-27 | fix(purity): calling a closure that may write properties forgets memo… | +0.1 % | -0.1 % | php-parser +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46552231799) |
| [`e765869f71`](https://github.com/vimeo/psalm/commit/e765869f71f6874c51aa7c8f77c797dfc8632602) | 2026-11-25 | Merge remote-tracking branch 'origin/6.x' | +0.1 % | +0.1 % | guzzle-promises +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46303467819) |
| [#12657](https://github.com/vimeo/psalm/pull/12657) | 2026-11-08 | fix(conditions): the right operand of && keeps what the left one guar… | +0.0 % | -0.1 % | wordpress +0.6 % | [1](https://github.com/orklah/psalm/actions/runs/46550116008) |
| [#15129](https://github.com/vimeo/psalm/pull/15129) | 2026-11-26 | Keep the taints of a value narrowed to a union with a scalar part | +0.0 % | -0.3 % | symfony +0.2 % | [1](https://github.com/orklah/psalm/actions/runs/46299178985) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14979](https://github.com/vimeo/psalm/pull/14979) | 2026-11-25 | fix(taint): an unpacked element no longer taints the parameter of ano… | -0.1 % | +0.2 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46279923400) |
| [#13651](https://github.com/vimeo/psalm/pull/13651) | 2026-11-19 | Report a sink of a variadic parameter once for an argument after its … | -0.1 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46329465177) |
| [#13824](https://github.com/vimeo/psalm/pull/13824) | 2026-11-15 | Apply loop conditions only where they hold | -0.0 % | -0.0 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46416420579) |
| [#15119](https://github.com/vimeo/psalm/pull/15119) | 2026-11-26 | Locate docblock issues on the tag's line when the node has no doc com… | -0.0 % | -0.4 % | amphp-amp -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46400748563) |
| [`fa80ab542b`](https://github.com/vimeo/psalm/commit/fa80ab542b28cb269a9bda6b3f48f1af4e8f49d5) | 2026-11-25 | Update the files composer build generates | -0.0 % | +0.3 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46231574514) |
| [#15494](https://github.com/vimeo/psalm/pull/15494) | 2026-11-30 | Fix taint flows of @psalm-taint-specialize objects through temporary … | -0.0 % | -0.8 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46512301601) |
| [`c40495e6db`](https://github.com/vimeo/psalm/commit/c40495e6dbde08a028f846f6a88670ae8fba2142) | 2026-11-30 | Perf: Tokenize type names in runs (#15473) | -0.0 % | +0.1 % | laravel -0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46405614841) |
| [`6f56332ec9`](https://github.com/vimeo/psalm/commit/6f56332ec9761080b9c17aee40badde56e4d5727) | 2026-11-26 | Skip the narrowed-variable check for variables that don't mention it … | -0.0 % | -1.3 % | guzzle-promises +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46351347267) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#14039](https://github.com/vimeo/psalm/pull/14039) | 2026-11-17 | Keep a mixed variable mixed after an if that only wrote its offsets | -0.0 % | +0.3 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46394065899) |
| [`e11ccdbe3e`](https://github.com/vimeo/psalm/commit/e11ccdbe3edab93053e15688f8220af91d15853d) | 2026-11-30 | Avoid copying unchanged tokens during type qualification (#15472) | -0.0 % | +0.2 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46402802835) |
| [#15215](https://github.com/vimeo/psalm/pull/15215) | 2026-11-27 | Keep static intersections bound to their receiver | -0.0 % | -1.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46296378681) |
| [#14708](https://github.com/vimeo/psalm/pull/14708) | 2026-11-23 | Fix Psalter ignoring autoloader and extraFiles when given a single pa… | -0.0 % | +0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46543095142) |
| [`cd2b9e31a7`](https://github.com/vimeo/psalm/commit/cd2b9e31a709d493cd7545c91eacdb5c9eddb1ea) | 2026-11-30 | perf(type-parser): remove the parse tree destructor #0 (#15471) | -0.0 % | -0.9 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46401818308) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#14400](https://github.com/vimeo/psalm/pull/14400) | 2026-11-20 | Report escaped values placed where their escaping doesn't protect them | +0.1 % | +3.2 % | webmozarts-assert +0.4 % | [1](https://github.com/orklah/psalm/actions/runs/46338717844) [2](https://github.com/orklah/psalm/actions/runs/46369189075) [3](https://github.com/orklah/psalm/actions/runs/46370038690) |
| [#14994](https://github.com/vimeo/psalm/pull/14994) | 2026-11-25 | Fix the template a class-string<T>\|T parameter binds from a class str… | +0.0 % | +1.5 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46280881331) |
| [#14167](https://github.com/vimeo/psalm/pull/14167) | 2026-11-19 | Forget the memoized results of the methods of an object when one of i… | +0.0 % | +1.2 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46315125456) |
| [#14450](https://github.com/vimeo/psalm/pull/14450) | 2026-11-23 | fix(loops): a property read in a loop feeds the property assigned fro… | +0.0 % | +1.1 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46425081837) |
| [#15124](https://github.com/vimeo/psalm/pull/15124) | 2026-11-26 | Keep side effects when the UnusedVariable fixer removes an assignment | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46540746434) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#14456](https://github.com/vimeo/psalm/pull/14456) | 2026-11-24 | fix(loops): a break that forgot a narrowed property or offset forgets… | +0.0 % | +1.0 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46236174273) |
| [#15422](https://github.com/vimeo/psalm/pull/15422) | 2026-11-30 | fix(loops): keep arithmetic exact on a variable the same pass assigne… | +0.0 % | +0.9 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46526318124) |
| [#14598](https://github.com/vimeo/psalm/pull/14598) | 2026-11-22 | ⭐️ Support star projection `*` in generic type arguments | +0.1 % | +0.8 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46557948360) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#15214](https://github.com/vimeo/psalm/pull/15214) | 2026-11-27 | Keep checking a method template's bound against an argument built in … | +0.0 % | +0.7 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46423392902) |
| [#14560](https://github.com/vimeo/psalm/pull/14560) | 2026-11-23 | fix(unused): array_column() reads the properties it takes as columns | +0.0 % | +0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46466178748) |
| [`cc768281bd`](https://github.com/vimeo/psalm/commit/cc768281bdd0485b24d782c623587f333bab784b) | 2026-11-24 | Keep the merged methods under the complexity limit | +0.0 % | +0.7 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46568814635) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-12-01 03:34:25 | step (inside an unexplained span) | [`12b26e8a5f`](https://github.com/vimeo/psalm/commit/12b26e8a5fd15ddc70523877367539ab0a7e1c3b) → [`cc768281bd`](https://github.com/vimeo/psalm/commit/cc768281bdd0485b24d782c623587f333bab784b) | +0.0 % | +0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46568814635) |
| 2026-12-01 03:28:45 | span (8 steps) | [`434758f983`](https://github.com/vimeo/psalm/commit/434758f9832adbf267452c3b95c8a2e3536da0b7) → [`8b0c12394e`](https://github.com/vimeo/psalm/commit/8b0c12394e588fc73748234b6802049fa2ba0500) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46568132104) |
| 2026-12-01 03:23:09 | step (random unmeasured step) | [`40eb52e26c`](https://github.com/vimeo/psalm/commit/40eb52e26c691fe43becf1f31a906728c72175ae) → [`52cdda2c2d`](https://github.com/vimeo/psalm/commit/52cdda2c2d6492c795c020afb4f97e9cc43675eb) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46567412089) |
| 2026-12-01 03:17:16 | step (inside an unexplained span) | [`c2adca1046`](https://github.com/vimeo/psalm/commit/c2adca10468cfd3e0711f86c80bea0f768a67430) → [`0eb64b2f7a`](https://github.com/vimeo/psalm/commit/0eb64b2f7a4d626d872df0e4aaa0b492b0b1ab8d) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46566619636) |
| 2026-12-01 03:10:54 | step (inside an unexplained span) | [`98fcf27d29`](https://github.com/vimeo/psalm/commit/98fcf27d29373b8ab76c59e199a09208dae115c6) → [`f655225c02`](https://github.com/vimeo/psalm/commit/f655225c0213cbe209c6d529856a47bfb31a0158) | +0.0 % | +0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46566002639) |
| 2026-12-01 03:05:53 | step (inside an unexplained span) | [`847d12547c`](https://github.com/vimeo/psalm/commit/847d12547c39eabd642a2ab07ca3a3b31da9b0f7) → [`1d02f4af33`](https://github.com/vimeo/psalm/commit/1d02f4af3394036d022370e8d296c2bb54a79de7) | +0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46565342728) |
| 2026-12-01 03:00:34 | control (repeat a measured step) | [`5eb3adffc6`](https://github.com/vimeo/psalm/commit/5eb3adffc629cc237d01832ce1c141b95782fe73) → [`2380fbada2`](https://github.com/vimeo/psalm/commit/2380fbada2de39ef28a43984b31da353675f2d92) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46564752813) |
| 2026-12-01 02:55:48 | step (random unmeasured step) | [`2e782402df`](https://github.com/vimeo/psalm/commit/2e782402df852782af0fe91998af6b68c5f99aaa) → [`bf99de3982`](https://github.com/vimeo/psalm/commit/bf99de3982fd3236490d2288f10691f218e506ab) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46564236673) |
| 2026-12-01 02:51:31 | step (inside an unexplained span) | [`718474fdb3`](https://github.com/vimeo/psalm/commit/718474fdb3337297243593ef8b5d614ae030dc7b) → [`6453dd4871`](https://github.com/vimeo/psalm/commit/6453dd4871846daf41621adcdcb84f44536abdc8) | +0.1 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46563611884) |
| 2026-12-01 02:46:32 | step (inside an unexplained span) | [`4bea44d0c2`](https://github.com/vimeo/psalm/commit/4bea44d0c27e929f39ddb4420563b8d770f797ec) → [`28f56ddbea`](https://github.com/vimeo/psalm/commit/28f56ddbeaf6bc0a28a2f5cffdb50e9d2cacb164) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46563047579) |
| 2026-12-01 02:41:58 | step (inside an unexplained span) | [`bbe6482140`](https://github.com/vimeo/psalm/commit/bbe648214011fecd8c39d4c8131058257eaa2394) → [`36bb7614a8`](https://github.com/vimeo/psalm/commit/36bb7614a870812be50a8f502482ccea5ea10597) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46562330946) |
| 2026-12-01 02:36:15 | step (random unmeasured step) | [`ad98d9ab8b`](https://github.com/vimeo/psalm/commit/ad98d9ab8b27516458be0421fcfbea6a1c00061d) → [`12c66b03e9`](https://github.com/vimeo/psalm/commit/12c66b03e91a0db41d3d22b941337f18f329c9ef) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46561447860) |
| 2026-12-01 02:29:22 | step (inside an unexplained span) | [`e2603ed227`](https://github.com/vimeo/psalm/commit/e2603ed227219ce05a855c306a495c9b2518c0a2) → [`f781eb8bf8`](https://github.com/vimeo/psalm/commit/f781eb8bf87ea393bb409009183f129e7f516e6b) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46560665754) |
| 2026-12-01 02:23:07 | step (inside an unexplained span) | [`dc7e1f4b1e`](https://github.com/vimeo/psalm/commit/dc7e1f4b1e7140e072fb0ce67f2be16287e7f935) → [`da15fca776`](https://github.com/vimeo/psalm/commit/da15fca77615facb67a4547f97e68abca94a67fb) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46559973733) |
| 2026-12-01 02:17:42 | step (random unmeasured step) | [`674344a362`](https://github.com/vimeo/psalm/commit/674344a362e6121ffae867be4966092f152b544a) → [`7ca2302935`](https://github.com/vimeo/psalm/commit/7ca230293577ed0dc76c239688b3e912608464a9) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46559421853) |
| 2026-12-01 02:13:22 | span (8 steps) | [`637a960b6f`](https://github.com/vimeo/psalm/commit/637a960b6f08faa5c3dd1fa23162e00fc4a1093c) → [`cb5f90344e`](https://github.com/vimeo/psalm/commit/cb5f90344ebe258e003a3b9ec9d2ae2a4f838d5b) | -0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46558707244) |
| 2026-12-01 02:07:49 | step (inside an unexplained span) | [`6a962f1129`](https://github.com/vimeo/psalm/commit/6a962f1129d70fe40adb484292d88ad55025296a) → [`9028ade768`](https://github.com/vimeo/psalm/commit/9028ade7688169cce5acae0489a9caa3fbe1c45c) | +0.1 % | +0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46557948360) |
| 2026-12-01 02:01:48 | step (random unmeasured step) | [`e19b4dbe3b`](https://github.com/vimeo/psalm/commit/e19b4dbe3b5fe936cd9ccf988669b1c342417880) → [`de33ab7d2c`](https://github.com/vimeo/psalm/commit/de33ab7d2c697c0aea82c356cd3f5568b33e5305) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46557255118) |
| 2026-12-01 01:56:24 | control (repeat a measured step) | [`b72246d45c`](https://github.com/vimeo/psalm/commit/b72246d45c0cd26746728f4dfe8737650f10177a) → [`e87baa303a`](https://github.com/vimeo/psalm/commit/e87baa303a1b2e58ac30f8e84114bb6813aa22a5) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46556399563) |
| 2026-12-01 01:49:39 | step (random unmeasured step) | [`6b19586724`](https://github.com/vimeo/psalm/commit/6b1958672469aabff18c4f039b6ad315af07d83b) → [`33d93f5ca1`](https://github.com/vimeo/psalm/commit/33d93f5ca1d52d751bb505bcc3f6a05780e73eb1) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46555766093) |

<!-- generated:end -->
