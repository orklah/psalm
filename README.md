# Historique des perfs de Psalm master

Mesure en continu les étapes de l’historique first-parent de `vimeo/psalm` master depuis `7.0.0` (surtout des merges de PR), chacune contre son premier parent, avec le harness `bin/perf` de vimeo/psalm master (même corpus, base et head côte à côte sur le même runner). Les résultats s’accumulent dans `data/`, la chronologie est dans `timeline.json` et ci-dessous.

## Fonctionnement

`.github/workflows/perf-history.yml` tourne en continu, une seule mesure à la fois (groupe de concurrence `perf-history`) : chaque run enregistré relance le suivant, et un cron toutes les 5 minutes reprend la main si la chaîne s’arrête. `bin/pick.php` choisit quoi mesurer, dans cet ordre :

1. **confirm** : une étape suspecte sur une seule mesure est re-mesurée (jusqu’à 4 fois) ;
2. **step (new merge)** : les étapes non mesurées des dernières 6 h, la plus récente d’abord (pour alerter vite sur les nouveaux merges ; au-delà, elles rejoignent le tirage) ;
3. tirage aléatoire :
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

_Mis à jour le 2026-11-28 22:30 UTC — 21 mesures, 17/1369 étapes pertinentes mesurées (1429 étapes depuis `7.0.0`, jusqu’à [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205))._

Bruit : pas encore assez de mesures A/A.

## Régressions confirmées

Aucune.

## À confirmer

Rien en attente.

## Courbes cumulées (étapes mesurées seulement)

Somme des effets des étapes mesurées, moyenne sur les projets (chaque projet pèse autant), en fin de journée.

```mermaid
xychart-beta
    title "Mémoire cumulée depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28"]
    y-axis "%"
    line [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0.02, 0.02, 0.02, 0.03, 0.06]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28"]
    y-axis "%"
    line [0, 0, 0, 0, 0, 0, -0.73, -0.73, -1.27, -1.58, -1.58, -1.58, -1.58, -1.58, -1.58, -1.58, -1.26, -1.26, -1.31, -1.31, -1.31, -1.31, -1.36, -1.36, -1.36, -1.44, -2.98]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | +0.0 % | -6.4 % | 17 |
| doctrine-orm | `4487f85040` | -0.0 % | -12.0 % | 16 |
| drupal | `2d587c5351` | +0.0 % | -6.2 % | 15 |
| guzzle-promises | `094d0ec418` | -0.0 % | -12.1 % | 17 |
| laravel | `1449bf2410` | +0.1 % | -0.8 % | 15 |
| monolog | `d7059e4c69` | +0.1 % | +1.0 % | 17 |
| php-parser | `9e33da9553` | +0.0 % | -1.7 % | 17 |
| phpunit | `4821376960` | +0.1 % | +1.3 % | 16 |
| psl | `f537759b58` | +0.0 % | +1.1 % | 16 |
| symfony | `4ac528bb8c` | +0.1 % | +3.7 % | 16 |
| tempest | `8fe1705c91` | +0.0 % | -1.9 % | 15 |
| webmozarts-assert | `8a163706bb` | +0.2 % | +1.3 % | 17 |
| wordpress | `97382397b2` | -0.0 % | -5.6 % | 15 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`b3dc12fe6c`](https://github.com/vimeo/psalm/commit/b3dc12fe6cf1f93a2ed82accfa61a918992110e0) → [`f915ebc51b`](https://github.com/vimeo/psalm/commit/f915ebc51b3a91937c175f19d90fb5c4e23a30a5) | 32 | +0.0 % / +0.0 % | +0.2 % / +0.0 % | 30 | [run](https://github.com/orklah/psalm/actions/runs/46196661142) |
| [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`bd8326f11e`](https://github.com/vimeo/psalm/commit/bd8326f11e4bcdaf93eca6e28610ed169565cf87) | 1427 | -12.1 % / +0.0 % | +17.3 % / -2.6 % | 1352 | [run](https://github.com/orklah/psalm/actions/runs/46191865322) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [`7a89828eff`](https://github.com/vimeo/psalm/commit/7a89828effba3d19c7b6f1509506a21613934d25) | 2026-11-24 | Merge remote-tracking branch 'origin/master' into merge-6x-into-maste… | +0.0 % | -0.1 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46192931442) |
| [#15220](https://github.com/vimeo/psalm/pull/15220) | 2026-11-28 | Resolve method calls named by known strings | +0.0 % | -0.2 % | laravel +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46188639785) |
| [#14452](https://github.com/vimeo/psalm/pull/14452) | 2026-11-27 | fix(taint): strval, implode and vsprintf return what __toString of th… | +0.0 % | -0.1 % | symfony +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46191372153) |
| [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | 2026-11-28 | Update the files composer build generates | +0.0 % | +0.4 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46194314327) |
| [#15231](https://github.com/vimeo/psalm/pull/15231) | 2026-11-28 | Intersect a template with an array shape | +0.0 % | +0.1 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46188153992) [2](https://github.com/orklah/psalm/actions/runs/46190103159) |
| [#15234](https://github.com/vimeo/psalm/pull/15234) | 2026-11-28 | Give each restarted Psalm process its own opcache on Windows | +0.0 % | +0.1 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46189145087) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | +0.0 % | -0.3 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46187209410) |
| [#13457](https://github.com/vimeo/psalm/pull/13457) | 2026-11-10 | Fix: whitespace around `\|` in docblock types drops union members or i… | +0.0 % | -0.1 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46191011929) |
| [#13282](https://github.com/vimeo/psalm/pull/13282) | 2026-11-11 | fix(constants): narrow static::CONSTANT separately from self::CONSTAN… | +0.0 % | -0.3 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46194802659) |
| [#13325](https://github.com/vimeo/psalm/pull/13325) | 2026-11-08 | Give MethodParamsProviderEvent the location of the call | +0.0 % | -0.7 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46196271879) |
| [#13126](https://github.com/vimeo/psalm/pull/13126) | 2026-11-20 | fix(unset): report a variable unset in a branch as possibly undefined… | +0.0 % | -0.1 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46190560881) |
| [#14192](https://github.com/vimeo/psalm/pull/14192) | 2026-11-18 | Fix template inference and a crash in static first-class callables | +0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46195150224) |
| [#13518](https://github.com/vimeo/psalm/pull/13518) | 2026-11-10 | Fix crash when scope summaries contain non-UTF-8 strings | -0.0 % | -0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46195338785) |
| [#15331](https://github.com/vimeo/psalm/pull/15331) | 2026-11-28 | Forget the detached mark of a reference when it is rebound or released | -0.0 % | -0.4 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46186324074) |
| [#15365](https://github.com/vimeo/psalm/pull/15365) | 2026-11-28 | perf(loops): a property not in scope at the start of a pass doesn't t… | -0.0 % | -0.8 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46193821205) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#15229](https://github.com/vimeo/psalm/pull/15229) | 2026-11-28 | Let a condition narrow arrays that can both be empty and object shape… | -0.0 % | -0.2 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46189627265) |
| [#15288](https://github.com/vimeo/psalm/pull/15288) | 2026-11-28 | fix(arguments): no crash for array_filter() and siblings called with … | -0.0 % | -0.4 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46187728348) [2](https://github.com/orklah/psalm/actions/runs/46195768123) |
| [#15365](https://github.com/vimeo/psalm/pull/15365) | 2026-11-28 | perf(loops): a property not in scope at the start of a pass doesn't t… | -0.0 % | -0.8 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46193821205) |
| [#15331](https://github.com/vimeo/psalm/pull/15331) | 2026-11-28 | Forget the detached mark of a reference when it is rebound or released | -0.0 % | -0.4 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46186324074) |
| [#13518](https://github.com/vimeo/psalm/pull/13518) | 2026-11-10 | Fix crash when scope summaries contain non-UTF-8 strings | -0.0 % | -0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46195338785) |
| [#14192](https://github.com/vimeo/psalm/pull/14192) | 2026-11-18 | Fix template inference and a crash in static first-class callables | +0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46195150224) |
| [#13126](https://github.com/vimeo/psalm/pull/13126) | 2026-11-20 | fix(unset): report a variable unset in a branch as possibly undefined… | +0.0 % | -0.1 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46190560881) |
| [#13325](https://github.com/vimeo/psalm/pull/13325) | 2026-11-08 | Give MethodParamsProviderEvent the location of the call | +0.0 % | -0.7 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46196271879) |
| [#13282](https://github.com/vimeo/psalm/pull/13282) | 2026-11-11 | fix(constants): narrow static::CONSTANT separately from self::CONSTAN… | +0.0 % | -0.3 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46194802659) |
| [#13457](https://github.com/vimeo/psalm/pull/13457) | 2026-11-10 | Fix: whitespace around `\|` in docblock types drops union members or i… | +0.0 % | -0.1 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46191011929) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | +0.0 % | -0.3 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46187209410) |
| [#15234](https://github.com/vimeo/psalm/pull/15234) | 2026-11-28 | Give each restarted Psalm process its own opcache on Windows | +0.0 % | +0.1 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46189145087) |
| [#15231](https://github.com/vimeo/psalm/pull/15231) | 2026-11-28 | Intersect a template with an array shape | +0.0 % | +0.1 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46188153992) [2](https://github.com/orklah/psalm/actions/runs/46190103159) |
| [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | 2026-11-28 | Update the files composer build generates | +0.0 % | +0.4 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46194314327) |
| [#14452](https://github.com/vimeo/psalm/pull/14452) | 2026-11-27 | fix(taint): strval, implode and vsprintf return what __toString of th… | +0.0 % | -0.1 % | symfony +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46191372153) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | 2026-11-28 | Update the files composer build generates | +0.0 % | +0.4 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46194314327) |
| [#14192](https://github.com/vimeo/psalm/pull/14192) | 2026-11-18 | Fix template inference and a crash in static first-class callables | +0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46195150224) |
| [#15231](https://github.com/vimeo/psalm/pull/15231) | 2026-11-28 | Intersect a template with an array shape | +0.0 % | +0.1 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46188153992) [2](https://github.com/orklah/psalm/actions/runs/46190103159) |
| [#15234](https://github.com/vimeo/psalm/pull/15234) | 2026-11-28 | Give each restarted Psalm process its own opcache on Windows | +0.0 % | +0.1 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46189145087) |
| [#13126](https://github.com/vimeo/psalm/pull/13126) | 2026-11-20 | fix(unset): report a variable unset in a branch as possibly undefined… | +0.0 % | -0.1 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46190560881) |
| [`7a89828eff`](https://github.com/vimeo/psalm/commit/7a89828effba3d19c7b6f1509506a21613934d25) | 2026-11-24 | Merge remote-tracking branch 'origin/master' into merge-6x-into-maste… | +0.0 % | -0.1 % | webmozarts-assert +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46192931442) |
| [#14452](https://github.com/vimeo/psalm/pull/14452) | 2026-11-27 | fix(taint): strval, implode and vsprintf return what __toString of th… | +0.0 % | -0.1 % | symfony +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46191372153) |
| [#13457](https://github.com/vimeo/psalm/pull/13457) | 2026-11-10 | Fix: whitespace around `\|` in docblock types drops union members or i… | +0.0 % | -0.1 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46191011929) |
| [#15229](https://github.com/vimeo/psalm/pull/15229) | 2026-11-28 | Let a condition narrow arrays that can both be empty and object shape… | -0.0 % | -0.2 % | doctrine-orm +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46189627265) |
| [#15220](https://github.com/vimeo/psalm/pull/15220) | 2026-11-28 | Resolve method calls named by known strings | +0.0 % | -0.2 % | laravel +0.1 % | [1](https://github.com/orklah/psalm/actions/runs/46188639785) |
| [#13282](https://github.com/vimeo/psalm/pull/13282) | 2026-11-11 | fix(constants): narrow static::CONSTANT separately from self::CONSTAN… | +0.0 % | -0.3 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46194802659) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | +0.0 % | -0.3 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46187209410) |
| [#15331](https://github.com/vimeo/psalm/pull/15331) | 2026-11-28 | Forget the detached mark of a reference when it is rebound or released | -0.0 % | -0.4 % | symfony +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46186324074) |
| [#15288](https://github.com/vimeo/psalm/pull/15288) | 2026-11-28 | fix(arguments): no crash for array_filter() and siblings called with … | -0.0 % | -0.4 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46187728348) [2](https://github.com/orklah/psalm/actions/runs/46195768123) |
| [#13518](https://github.com/vimeo/psalm/pull/13518) | 2026-11-10 | Fix crash when scope summaries contain non-UTF-8 strings | -0.0 % | -0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46195338785) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-28 22:30:39 | span (32 steps) | [`b3dc12fe6c`](https://github.com/vimeo/psalm/commit/b3dc12fe6cf1f93a2ed82accfa61a918992110e0) → [`f915ebc51b`](https://github.com/vimeo/psalm/commit/f915ebc51b3a91937c175f19d90fb5c4e23a30a5) | +0.0 % | +0.2 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46196661142) |
| 2026-11-28 22:26:21 | step (inside an unexplained span) | [`974db42721`](https://github.com/vimeo/psalm/commit/974db42721fd5dcb7f849c3a32902db0b8e7308b) → [`5f0a5c3252`](https://github.com/vimeo/psalm/commit/5f0a5c32525ee169f4a5e8a48dfa30ff5b6c1124) | +0.0 % | -0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46196271879) |
| 2026-11-28 22:21:47 | control (repeat a measured step) | [`a89d369cfd`](https://github.com/vimeo/psalm/commit/a89d369cfd97a96b46905da701a3d89f80b6ba53) → [`e7f78287e5`](https://github.com/vimeo/psalm/commit/e7f78287e59ccddb158cf9ea34f114e275ec5ce4) | -0.0 % | -0.0 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46195768123) |
| 2026-11-28 22:15:49 | step (inside an unexplained span) | [`8db2487e9c`](https://github.com/vimeo/psalm/commit/8db2487e9c0b155edbc495e03198173cfb87c691) → [`58aa90687e`](https://github.com/vimeo/psalm/commit/58aa90687e0b53120f5ff88aedd5afa9d640f6bb) | -0.0 % | -0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46195338785) |
| 2026-11-28 22:10:46 | step (inside an unexplained span) | [`f3d08eb723`](https://github.com/vimeo/psalm/commit/f3d08eb723f12149d88792c64dc14a8940689743) → [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) | +0.0 % | +0.3 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46195150224) |
| 2026-11-28 22:08:40 | step (inside an unexplained span) | [`0a22657a03`](https://github.com/vimeo/psalm/commit/0a22657a03a08ffcbefcd802fed6bc3335299ee7) → [`9b77d36ceb`](https://github.com/vimeo/psalm/commit/9b77d36cebd32acbf0541b15f06861e457eaf9b5) | +0.0 % | -0.3 % | warn | [run](https://github.com/orklah/psalm/actions/runs/46194802659) |
| 2026-11-28 22:04:40 | step (new merge) | [`a7ac8403d5`](https://github.com/vimeo/psalm/commit/a7ac8403d50a1b90bc59d90b4057498ec340f83e) → [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46194314327) |
| 2026-11-28 21:59:02 | step (new merge) | [`bd8326f11e`](https://github.com/vimeo/psalm/commit/bd8326f11e4bcdaf93eca6e28610ed169565cf87) → [`a7ac8403d5`](https://github.com/vimeo/psalm/commit/a7ac8403d50a1b90bc59d90b4057498ec340f83e) | -0.0 % | -0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46193821205) |
| 2026-11-28 21:52:51 | step (inside an unexplained span) | [`914dac02da`](https://github.com/vimeo/psalm/commit/914dac02da6176cfd6915d343f34c9db217a8fe2) → [`7a89828eff`](https://github.com/vimeo/psalm/commit/7a89828effba3d19c7b6f1509506a21613934d25) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46192931442) |
| 2026-11-28 21:42:13 | span (since 7.0.0) | [`618ca49c75`](https://github.com/vimeo/psalm/commit/618ca49c75d3fd828e58ee76f166329bb56794e7) → [`bd8326f11e`](https://github.com/vimeo/psalm/commit/bd8326f11e4bcdaf93eca6e28610ed169565cf87) | -12.1 % | +17.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46191865322) |
| 2026-11-28 21:29:45 | step (random unmeasured step) | [`290069e30c`](https://github.com/vimeo/psalm/commit/290069e30c7accfd0e53ca667d7b9485a859f2f2) → [`ad98d9ab8b`](https://github.com/vimeo/psalm/commit/ad98d9ab8b27516458be0421fcfbea6a1c00061d) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46191372153) |
| 2026-11-28 21:23:42 | step (random unmeasured step) | [`129ca68e7e`](https://github.com/vimeo/psalm/commit/129ca68e7e926921d1c32c735f1cc2f6dfba3f6b) → [`5bfc93538b`](https://github.com/vimeo/psalm/commit/5bfc93538b50b48eff2595639d430c16736562fe) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46191011929) |
| 2026-11-28 21:19:40 | step (random unmeasured step) | [`2512bde3e9`](https://github.com/vimeo/psalm/commit/2512bde3e913676d069541c66d1f3b45303001e2) → [`7cb04944b1`](https://github.com/vimeo/psalm/commit/7cb04944b1dd63cfb2a4d0d2768726407340cb81) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46190560881) |
| 2026-11-28 21:14:23 | control (repeat a measured step) | [`40eb52e26c`](https://github.com/vimeo/psalm/commit/40eb52e26c691fe43becf1f31a906728c72175ae) → [`52cdda2c2d`](https://github.com/vimeo/psalm/commit/52cdda2c2d6492c795c020afb4f97e9cc43675eb) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46190103159) |
| 2026-11-28 21:09:16 | step (new merge) | [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) → [`1fd4cfdcfc`](https://github.com/vimeo/psalm/commit/1fd4cfdcfc80e8eab8201a061650cd3f21f43b3c) | -0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46189627265) |
| 2026-11-28 21:03:46 | step (new merge) | [`1fd4cfdcfc`](https://github.com/vimeo/psalm/commit/1fd4cfdcfc80e8eab8201a061650cd3f21f43b3c) → [`c966ac090b`](https://github.com/vimeo/psalm/commit/c966ac090b283e6650535cb0029ad62ece4535bb) | +0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46189145087) |
| 2026-11-28 20:58:24 | step (new merge) | [`c966ac090b`](https://github.com/vimeo/psalm/commit/c966ac090b283e6650535cb0029ad62ece4535bb) → [`40eb52e26c`](https://github.com/vimeo/psalm/commit/40eb52e26c691fe43becf1f31a906728c72175ae) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46188639785) |
| 2026-11-28 20:52:17 | step (new merge) | [`40eb52e26c`](https://github.com/vimeo/psalm/commit/40eb52e26c691fe43becf1f31a906728c72175ae) → [`52cdda2c2d`](https://github.com/vimeo/psalm/commit/52cdda2c2d6492c795c020afb4f97e9cc43675eb) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46188153992) |
| 2026-11-28 20:46:35 | step (new merge) | [`a89d369cfd`](https://github.com/vimeo/psalm/commit/a89d369cfd97a96b46905da701a3d89f80b6ba53) → [`e7f78287e5`](https://github.com/vimeo/psalm/commit/e7f78287e59ccddb158cf9ea34f114e275ec5ce4) | -0.0 % | -0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46187728348) |
| 2026-11-28 20:41:34 | step (new merge) | [`e7f78287e5`](https://github.com/vimeo/psalm/commit/e7f78287e59ccddb158cf9ea34f114e275ec5ce4) → [`f20d070ec2`](https://github.com/vimeo/psalm/commit/f20d070ec2d734c0164c2765a7a9e3944cd19e4e) | +0.0 % | -0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46187209410) |

<!-- generated:end -->
