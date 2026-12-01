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

_Mis à jour le 2026-12-01 01:23 UTC — 509 mesures, 374/1426 étapes pertinentes mesurées (1489 étapes depuis `7.0.0`, jusqu’à [`b4f69099f1`](https://github.com/vimeo/psalm/commit/b4f69099f186586abd8478e6ab04284b8d611748))._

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
    line [0, 0.01, 0.01, 0.02, 0.05, 0.06, 0.16, 0.15, 0.16, 0.18, 0.18, -3.99, -3.9, -3.9, -3.84, -3.83, -3.69, -3.48, -3.34, -3.33, -3.33, -2.86, -2.82, -2.32, -2.28, -2.16, -2.16, -2.16, -2.05]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29", "11-30"]
    y-axis "%"
    line [0.01, 0.24, -0.17, 0.64, -0.11, -0.14, -4.07, -4.85, -4.34, -6.22, -7.14, -3.42, -4.95, -5.03, -6.92, -6.72, -8.28, -6.65, -5.18, -4.72, -5.91, -6.02, -3.8, -3.2, -4.56, -3.96, -4.85, -5.75, -7.07]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +3.5 % | -40.5 % | 374 |
| doctrine-orm | `4487f85040` | -6.2 % | -7.0 % | 374 |
| drupal | `2d587c5351` | -3.4 % | -7.4 % | 372 |
| guzzle-promises | `094d0ec418` | +1.9 % | +0.2 % | 374 |
| laravel | `1449bf2410` | -1.3 % | -37.9 % | 372 |
| monolog | `d7059e4c69` | -3.2 % | +2.4 % | 374 |
| php-parser | `9e33da9553` | -1.7 % | +8.6 % | 372 |
| phpunit | `4821376960` | -3.2 % | +20.2 % | 374 |
| psl | `f537759b58` | -1.6 % | +4.8 % | 372 |
| symfony | `bf87b9fa8f` | -6.6 % | -6.2 % | 365 |
| tempest | `8fe1705c91` | +0.5 % | -6.6 % | 372 |
| webmozarts-assert | `8a163706bb` | +5.0 % | -43.8 % | 374 |
| wordpress | `97382397b2` | -9.7 % | +63.5 % | 372 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7ca2302935`](https://github.com/vimeo/psalm/commit/7ca230293577ed0dc76c239688b3e912608464a9) | 16 | +0.0 % / +0.0 % | -0.7 % / -1.2 % | 11 | [run](https://github.com/orklah/psalm/actions/runs/46538481515) |
| [`6b38ec2c65`](https://github.com/vimeo/psalm/commit/6b38ec2c653d4cb6b19e36e69a21b1256080cf7c) → [`27a59df3eb`](https://github.com/vimeo/psalm/commit/27a59df3ebf21fff9425c4d4c5ed168e93cb90d6) | 64 | +0.1 % / +0.0 % | +0.8 % / -0.7 % | 56 | [run](https://github.com/orklah/psalm/actions/runs/46536810282) |
| [`d4779facdd`](https://github.com/vimeo/psalm/commit/d4779facddcfec9d35746a465bf38a8792f09f04) → [`58aa90687e`](https://github.com/vimeo/psalm/commit/58aa90687e0b53120f5ff88aedd5afa9d640f6bb) | 8 | +0.0 % / -0.0 % | -0.3 % / +0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46521061042) |
| [`014b81bdf8`](https://github.com/vimeo/psalm/commit/014b81bdf85be92330da6ac1617af10d00669639) → [`b342ca87f9`](https://github.com/vimeo/psalm/commit/b342ca87f9f40b5fda23f35290f55a1a113e4068) | 8 | +0.0 % / +0.0 % | -0.8 % / -0.1 % | 4 | [run](https://github.com/orklah/psalm/actions/runs/46520246595) |
| [`fce0108542`](https://github.com/vimeo/psalm/commit/fce01085428c460f336521acd37711362a79c8e3) → [`32b410c2e6`](https://github.com/vimeo/psalm/commit/32b410c2e60dbb565dc523c829f2f66293bda6f0) | 32 | +0.1 % / +0.0 % | +0.3 % / +0.2 % | 26 | [run](https://github.com/orklah/psalm/actions/runs/46519316659) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`be91d660c7`](https://github.com/vimeo/psalm/commit/be91d660c7a8ac29636d493b3ea5480b1c67e9ca) | 1471 | -12.0 % / -2.1 % | +14.8 % / -7.5 % | 1052 | [run](https://github.com/orklah/psalm/actions/runs/46503056223) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`6352f8ca3d`](https://github.com/vimeo/psalm/commit/6352f8ca3d815176abbc7f8c56fe12dbd6a47bae) | 1468 | -12.0 % / -2.1 % | +15.5 % / -7.4 % | 1052 | [run](https://github.com/orklah/psalm/actions/runs/46489487472) |
| [`e2603ed227`](https://github.com/vimeo/psalm/commit/e2603ed227219ce05a855c306a495c9b2518c0a2) → [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) | 64 | +0.1 % / +0.1 % | -0.8 % / -1.0 % | 46 | [run](https://github.com/orklah/psalm/actions/runs/46476317796) |
| [`2da2040e23`](https://github.com/vimeo/psalm/commit/2da2040e23d8b54e61be22618bd53517b6bd43df) → [`472dc11acf`](https://github.com/vimeo/psalm/commit/472dc11acf181497607d1b7ea55cabf0d6d7dc5d) | 8 | -0.0 % / +0.0 % | -0.1 % / +0.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46475401645) |
| [`708bf98874`](https://github.com/vimeo/psalm/commit/708bf98874d359acbdcedb84f8624e9ec215867d) → [`1be6e367ba`](https://github.com/vimeo/psalm/commit/1be6e367ba239389b5b7f2dab0e41f4142d3323e) | 32 | +0.0 % / +0.0 % | +0.2 % / +2.2 % | 22 | [run](https://github.com/orklah/psalm/actions/runs/46472170806) |
| [`cad5c51fa0`](https://github.com/vimeo/psalm/commit/cad5c51fa0342a3cab322c1697c89f1561de0afb) → [`9fff9a5170`](https://github.com/vimeo/psalm/commit/9fff9a51700565bacdcb3a2fb381116740f53149) | 64 | -1.1 % / +0.0 % | +0.9 % / +1.4 % | 40 | [run](https://github.com/orklah/psalm/actions/runs/46467300642) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`ab8c4e5092`](https://github.com/vimeo/psalm/commit/ab8c4e50925ac6098a5bd4079b0d10d5b54b651d) | 1467 | -12.0 % / -2.1 % | +16.3 % / -7.2 % | 1052 | [run](https://github.com/orklah/psalm/actions/runs/46461045167) |
| [`f4d20eb3cd`](https://github.com/vimeo/psalm/commit/f4d20eb3cd50eaac079ba92ffd5c119bceca335f) → [`6ac6a2ac55`](https://github.com/vimeo/psalm/commit/6ac6a2ac55703efe180026d470a942a4d422caf9) | 32 | +0.1 % / +0.0 % | +1.2 % / -1.6 % | 25 | [run](https://github.com/orklah/psalm/actions/runs/46450723782) |
| [`552ec0d66a`](https://github.com/vimeo/psalm/commit/552ec0d66a2bf3083e93f1b14ce243ec47cd0a35) → [`c2ce1af8db`](https://github.com/vimeo/psalm/commit/c2ce1af8db6d73cf8b11bc2d05ec0d85b9e5de2a) | 8 | +0.0 % / -0.0 % | -0.1 % / +0.1 % | 6 | [run](https://github.com/orklah/psalm/actions/runs/46414739081) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`57b980e3d9`](https://github.com/vimeo/psalm/commit/57b980e3d9fa2266bc0848db1c6543a13a1c8b0c) | 1458 | -12.0 % / -2.2 % | +13.3 % / -7.8 % | 1052 | [run](https://github.com/orklah/psalm/actions/runs/46410626062) |
| [`d587ee474c`](https://github.com/vimeo/psalm/commit/d587ee474cc48d76e2ca595fadc963cb0f84a604) → [`feca249d5d`](https://github.com/vimeo/psalm/commit/feca249d5d1da4000b7cdfce2500737f4c9eecb8) | 16 | +0.0 % / +0.0 % | -0.0 % / +0.0 % | 11 | [run](https://github.com/orklah/psalm/actions/runs/46409276848) |
| [`49a8baef0a`](https://github.com/vimeo/psalm/commit/49a8baef0a907bfaeb399a19e2dfa7341d2aaae8) → [`95662739df`](https://github.com/vimeo/psalm/commit/95662739dfceaf2cb3e1797ea8cf4de0543c0634) | 16 | +0.1 % / +0.0 % | +0.1 % / -0.5 % | 13 | [run](https://github.com/orklah/psalm/actions/runs/46408290434) |
| [`e3250d13ba`](https://github.com/vimeo/psalm/commit/e3250d13bab421024b36c842676a8cf2f2ab2dde) → [`6ac6a2ac55`](https://github.com/vimeo/psalm/commit/6ac6a2ac55703efe180026d470a942a4d422caf9) | 8 | +0.0 % / +0.0 % | +0.2 % / -0.1 % | 7 | [run](https://github.com/orklah/psalm/actions/runs/46399889582) |
| [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 149 | +0.8 % / +0.5 % | +5.9 % / +1.7 % | 109 | [run](https://github.com/orklah/psalm/actions/runs/46378484078) |
| [`201dea0fc5`](https://github.com/vimeo/psalm/commit/201dea0fc5863859871c0d46f86e0e9e167974d8) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 149 | -0.1 % / +0.5 % | +4.8 % / +1.7 % | 109 | [run](https://github.com/orklah/psalm/actions/runs/46377730867) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#14683](https://github.com/vimeo/psalm/pull/14683) | 2026-11-23 | Report the extensions the PHP 8.6 stub image doesn't build yet | +0.4 % | +1.0 % | amphp-amp +1.8 % | [1](https://github.com/orklah/psalm/actions/runs/46394869801) |
| [#14177](https://github.com/vimeo/psalm/pull/14177) | 2026-11-19 | Read a dynamic property as what the object holds under its name | +0.1 % | +0.4 % | laravel +1.1 % | [1](https://github.com/orklah/psalm/actions/runs/46349024820) |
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
| [#14279](https://github.com/vimeo/psalm/pull/14279) | 2026-11-19 | Keep the key and value types when iterating over a nullable or falsab… | +0.0 % | +0.1 % | symfony +0.3 % | [1](https://github.com/orklah/psalm/actions/runs/46484853913) |
| [#12753](https://github.com/vimeo/psalm/pull/12753) | 2026-11-08 | parent::/self::/static:: calls of a method returning $this return $th… | +0.0 % | +0.0 % | phpunit +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46331518305) |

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
| [#15086](https://github.com/vimeo/psalm/pull/15086) | 2026-11-26 | Report constructor property promotion before PHP 8.0 | +0.0 % | +0.8 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46470904217) |
| [#12827](https://github.com/vimeo/psalm/pull/12827) | 2026-11-08 | fix(properties): a property typed with an imported alias is invariant… | +0.0 % | +0.8 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46260287447) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#15214](https://github.com/vimeo/psalm/pull/15214) | 2026-11-27 | Keep checking a method template's bound against an argument built in … | +0.0 % | +0.7 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46423392902) |
| [#14560](https://github.com/vimeo/psalm/pull/14560) | 2026-11-23 | fix(unused): array_column() reads the properties it takes as columns | +0.0 % | +0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46466178748) |
| [#12854](https://github.com/vimeo/psalm/pull/12854) | 2026-11-05 | fix(config): count referencedFunction issue handler suppressions | +0.0 % | +0.7 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46452704284) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-12-01 01:23:52 | step (random unmeasured step) | [`207e99f914`](https://github.com/vimeo/psalm/commit/207e99f91480c8e8170b857c240795aec50bbff6) → [`71009f7c56`](https://github.com/vimeo/psalm/commit/71009f7c56de3fadf3b00283f1432cc5e443b6a8) | +0.1 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46552231799) |
| 2026-12-01 01:18:01 | aa (same commit on both sides (noise)) | [`b01ae932f0`](https://github.com/vimeo/psalm/commit/b01ae932f0825789d2e66ee4de8d199fcd289c87) → [`b01ae932f0`](https://github.com/vimeo/psalm/commit/b01ae932f0825789d2e66ee4de8d199fcd289c87) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46551560717) |
| 2026-12-01 01:13:06 | step (random unmeasured step) | [`6480ee65f2`](https://github.com/vimeo/psalm/commit/6480ee65f252d9829b0c5a49d44c1fa263babfa2) → [`98a2dca158`](https://github.com/vimeo/psalm/commit/98a2dca1586fde15b7b7c53a7c3257eb8ce52265) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46550878920) |
| 2026-12-01 01:08:05 | step (inside an unexplained span) | [`6130439923`](https://github.com/vimeo/psalm/commit/613043992318ea3355de3ace8f7889750df5477b) → [`c8241f098e`](https://github.com/vimeo/psalm/commit/c8241f098e798b430e89a564abab2daadf39dc90) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46550116008) |
| 2026-12-01 01:02:20 | step (inside an unexplained span) | [`54fc05a966`](https://github.com/vimeo/psalm/commit/54fc05a9660c82fa0b3062499cb546eb4c9187fe) → [`107a42d1ca`](https://github.com/vimeo/psalm/commit/107a42d1ca5c744c8d0849d6f07506d98b476bdb) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46549359987) |
| 2026-12-01 00:56:53 | step (random unmeasured step) | [`0eab7bb5c9`](https://github.com/vimeo/psalm/commit/0eab7bb5c9639e0fd0553d96b1ff1f934a91aa0e) → [`ad7fbf003f`](https://github.com/vimeo/psalm/commit/ad7fbf003f9787d80430f953b0fde48c0e1565b9) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46548714577) |
| 2026-12-01 00:52:01 | step (inside an unexplained span) | [`1b5d5dfdbc`](https://github.com/vimeo/psalm/commit/1b5d5dfdbcf3764951e5ce1b63cac52522baf070) → [`0311f3e680`](https://github.com/vimeo/psalm/commit/0311f3e680e436cece84b1b9f932f0bc0994fc17) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46547834773) |
| 2026-12-01 00:45:35 | step (random unmeasured step) | [`5c8ff9bca4`](https://github.com/vimeo/psalm/commit/5c8ff9bca41f6d63d050a4f06bc88de68c67162b) → [`03f4cb7f63`](https://github.com/vimeo/psalm/commit/03f4cb7f634a575191250cf78e1ff1b4f9308c6f) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46547110226) |
| 2026-12-01 00:40:20 | step (random unmeasured step) | [`df8cd983bc`](https://github.com/vimeo/psalm/commit/df8cd983bc6c4a3f4401e8a38cff0938c3210474) → [`c83cfb0d98`](https://github.com/vimeo/psalm/commit/c83cfb0d988fff2fe266508d3931d60065b7dbbd) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46546243617) |
| 2026-12-01 00:33:54 | step (inside an unexplained span) | [`fc220568bc`](https://github.com/vimeo/psalm/commit/fc220568bcc822046026579f84616b43cd89410a) → [`b02af830e7`](https://github.com/vimeo/psalm/commit/b02af830e7822f1256ef843b280d7ec106402ec7) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46545325282) |
| 2026-12-01 00:27:11 | step (random unmeasured step) | [`0ae0b17baa`](https://github.com/vimeo/psalm/commit/0ae0b17baacde46c14631260b170053accd11c64) → [`a89b642f53`](https://github.com/vimeo/psalm/commit/a89b642f534c6a14b35b3c38607ac5645065f62f) | +0.0 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46544674618) |
| 2026-12-01 00:22:26 | step (random unmeasured step) | [`d81b766163`](https://github.com/vimeo/psalm/commit/d81b76616369b8609f505bd9f8455cba798ca305) → [`c532255eb6`](https://github.com/vimeo/psalm/commit/c532255eb68e292f1f72df567709523f53f285c1) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46543872887) |
| 2026-12-01 00:16:44 | step (inside an unexplained span) | [`ca21991e6b`](https://github.com/vimeo/psalm/commit/ca21991e6bdea313605e65fbe2ba38007ef7fb2f) → [`0d179c07f5`](https://github.com/vimeo/psalm/commit/0d179c07f545a71f95032dba90da98a0dbe4a17d) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46543095142) |
| 2026-12-01 00:11:16 | aa (same commit on both sides (noise)) | [`8eeb2a036b`](https://github.com/vimeo/psalm/commit/8eeb2a036b2cc5dc486a569c49ea3ab290fa7abe) → [`8eeb2a036b`](https://github.com/vimeo/psalm/commit/8eeb2a036b2cc5dc486a569c49ea3ab290fa7abe) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46542313519) |
| 2026-12-01 00:05:48 | step (random unmeasured step) | [`d44a97da12`](https://github.com/vimeo/psalm/commit/d44a97da120c2faa146542e4a289e608dc1de075) → [`721a888634`](https://github.com/vimeo/psalm/commit/721a8886345d8ab6da33156da85e7ad6a1239740) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46541650368) |
| 2026-12-01 00:01:10 | step (inside an unexplained span) | [`56ae7b1079`](https://github.com/vimeo/psalm/commit/56ae7b107913d18925fa0ed7b30b6d1fdbd233cf) → [`13f7a8ce97`](https://github.com/vimeo/psalm/commit/13f7a8ce9762fb3731a8102d491c0a121c2512f3) | +0.0 % | +1.0 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46540746434) |
| 2026-11-30 23:54:47 | step (inside an unexplained span) | [`290069e30c`](https://github.com/vimeo/psalm/commit/290069e30c7accfd0e53ca667d7b9485a859f2f2) → [`ad98d9ab8b`](https://github.com/vimeo/psalm/commit/ad98d9ab8b27516458be0421fcfbea6a1c00061d) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46539855171) |
| 2026-11-30 23:48:26 | step (random unmeasured step) | [`f520ba71fb`](https://github.com/vimeo/psalm/commit/f520ba71fbdd7c20f8b638680031c87b5991abff) → [`eacc97362a`](https://github.com/vimeo/psalm/commit/eacc97362a5e68a6d04e75abe9bc0fdd5c19c47e) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46539202798) |
| 2026-11-30 23:43:58 | span (16 steps) | [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7ca2302935`](https://github.com/vimeo/psalm/commit/7ca230293577ed0dc76c239688b3e912608464a9) | +0.0 % | -0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46538481515) |
| 2026-11-30 23:38:53 | step (inside an unexplained span) | [`e63cd9fdec`](https://github.com/vimeo/psalm/commit/e63cd9fdec6eeddee714ef2f07a5d0308932db5e) → [`81acf71bc7`](https://github.com/vimeo/psalm/commit/81acf71bc7acf653585a288137b69505548cc9c9) | +0.0 % | +0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46537555729) |

<!-- generated:end -->
