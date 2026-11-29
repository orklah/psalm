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

_Mis à jour le 2026-11-29 03:34 UTC — 52 mesures, 22/1373 étapes pertinentes mesurées (1434 étapes depuis `7.0.0`, jusqu’à [`a04057e888`](https://github.com/vimeo/psalm/commit/a04057e888a9dbe29d4f9213b78385d56dc4f37a))._

Bruit mesuré (A/A, 2 mesures) : écart-type 0.00 % en mémoire, 0.22 % en temps.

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
    line [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -4.16, -3.66, -3.66, -3.66, -3.66, -3.65]
```

```mermaid
xychart-beta
    title "Temps cumulé depuis 7.0.0 (%)"
    x-axis ["11-02", "11-03", "11-04", "11-05", "11-06", "11-07", "11-08", "11-09", "11-10", "11-11", "11-12", "11-13", "11-14", "11-15", "11-16", "11-17", "11-18", "11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25", "11-26", "11-27", "11-28", "11-29"]
    y-axis "%"
    line [0, 0, 0, 0, 0, 0, 0.11, 0.11, 0.11, -0.07, -0.07, 4.55, 3.57, 3.77, 3.77, 3.77, 3.77, 3.77, 3.77, 3.85, 3.85, 3.85, 4.23, 4.11, 4.11, 4.11, 3.15, 4.87]
```

| Projet | Ref | Mémoire cumulée | Temps cumulé | Étapes |
|---|---|---|---|---|
| amphp-amp | `73c38b323f` | -0.3 % | -0.2 % | 22 |
| doctrine-orm | `4487f85040` | -6.7 % | +1.9 % | 22 |
| drupal | `2d587c5351` | -4.7 % | +1.6 % | 22 |
| guzzle-promises | `094d0ec418` | -0.8 % | +10.1 % | 22 |
| laravel | `1449bf2410` | -2.9 % | +6.4 % | 22 |
| monolog | `d7059e4c69` | -3.4 % | +3.1 % | 22 |
| php-parser | `9e33da9553` | -3.3 % | +13.7 % | 22 |
| phpunit | `4821376960` | -3.7 % | +1.8 % | 22 |
| psl | `f537759b58` | -2.0 % | +10.6 % | 22 |
| symfony | `bf87b9fa8f` | -8.0 % | +4.8 % | 14 |
| tempest | `8fe1705c91` | -0.8 % | +4.8 % | 22 |
| webmozarts-assert | `8a163706bb` | +1.3 % | -1.2 % | 22 |
| wordpress | `97382397b2` | -11.8 % | +8.3 % | 22 |

## Spans

Mesure directe d’un intervalle, comparée à la somme des étapes mesurées dedans. Un écart au-delà de 1 % (mémoire) ou 5 % (temps) fait mesurer en priorité ses étapes non mesurées.

| Base → head | Étapes | Mémoire (span / étapes) | Temps (span / étapes) | Non mesurées | Run |
|---|---|---|---|---|---|
| [`f9c2a56b71`](https://github.com/vimeo/psalm/commit/f9c2a56b71efcadd0c05658f6fb5b38bf9b0ee29) → [`306b998fcd`](https://github.com/vimeo/psalm/commit/306b998fcd46b5ac90d9edb3b000f698ff0b631b) | 32 | -0.0 % / +0.0 % | +0.6 % / +0.0 % | 30 | [run](https://github.com/orklah/psalm/actions/runs/46220662124) |
| [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7320ad4dc8`](https://github.com/vimeo/psalm/commit/7320ad4dc8925074699366814eeef1abc4cb9e13) | 32 | +0.1 % / +0.0 % | -0.5 % / -0.2 % | 30 | [run](https://github.com/orklah/psalm/actions/runs/46216941885) |
| [`12b26e8a5f`](https://github.com/vimeo/psalm/commit/12b26e8a5fd15ddc70523877367539ab0a7e1c3b) → [`0d31b05c3b`](https://github.com/vimeo/psalm/commit/0d31b05c3bb0a99c3af9f5e8dd12761314d812fd) | 8 | +0.0 % / +0.0 % | +0.6 % / +0.0 % | 8 | [run](https://github.com/orklah/psalm/actions/runs/46215619936) |
| [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) → [`a7ac8403d5`](https://github.com/vimeo/psalm/commit/a7ac8403d50a1b90bc59d90b4057498ec340f83e) | 10 | +0.0 % / -0.0 % | -0.6 % / -1.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46212547889) |
| [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) → [`a7ac8403d5`](https://github.com/vimeo/psalm/commit/a7ac8403d50a1b90bc59d90b4057498ec340f83e) | 10 | +0.0 % / -0.0 % | -0.9 % / -1.0 % | 5 | [run](https://github.com/orklah/psalm/actions/runs/46212068202) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) | 130 | +0.3 % / +0.0 % | +2.6 % / +0.0 % | 125 | [run](https://github.com/orklah/psalm/actions/runs/46211667956) |
| [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) → [`e9918269e6`](https://github.com/vimeo/psalm/commit/e9918269e6dbf9cfc8ea3cdfaf41a929515d07dc) | 130 | +0.3 % / +0.0 % | +1.6 % / +0.0 % | 125 | [run](https://github.com/orklah/psalm/actions/runs/46211223711) |
| [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) → [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) | 201 | +0.2 % / +0.5 % | +4.3 % / +0.2 % | 183 | [run](https://github.com/orklah/psalm/actions/runs/46210812795) |
| [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) → [`c2994e8cb1`](https://github.com/vimeo/psalm/commit/c2994e8cb18ad2ed532d72e4b95eb969639d5af3) | 201 | +0.2 % / +0.5 % | +5.1 % / +0.2 % | 183 | [run](https://github.com/orklah/psalm/actions/runs/46210373177) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 152 | -0.0 % / +0.0 % | +2.8 % / +0.0 % | 148 | [run](https://github.com/orklah/psalm/actions/runs/46209607719) |
| [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) → [`c55cedc048`](https://github.com/vimeo/psalm/commit/c55cedc048aa9f2e8add0a6e4fd2754265f2837c) | 152 | -0.0 % / +0.0 % | +1.7 % / +0.0 % | 148 | [run](https://github.com/orklah/psalm/actions/runs/46208924702) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 155 | -6.8 % / +0.0 % | -2.7 % / +0.1 % | 148 | [run](https://github.com/orklah/psalm/actions/runs/46208197715) |
| [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) → [`11ded6cb8d`](https://github.com/vimeo/psalm/commit/11ded6cb8dae91ced2889895a9ae4231ec178cc2) | 155 | -6.8 % / +0.0 % | -3.1 % / +0.1 % | 148 | [run](https://github.com/orklah/psalm/actions/runs/46207366069) |
| [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) → [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) | 213 | +0.8 % / -0.0 % | +5.2 % / +0.2 % | 208 | [run](https://github.com/orklah/psalm/actions/runs/46206723448) |
| [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) → [`9e0d0f88bc`](https://github.com/vimeo/psalm/commit/9e0d0f88bc0a4233357a9aeb4b32da060644e196) | 213 | +0.8 % / -0.0 % | +5.6 % / +0.2 % | 208 | [run](https://github.com/orklah/psalm/actions/runs/46206091426) |
| [`5ae5547150`](https://github.com/vimeo/psalm/commit/5ae5547150b3b097f8027e64770abaf1a5ef761c) → [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) | 104 | -6.0 % / -4.2 % | +0.9 % / +3.6 % | 94 | [run](https://github.com/orklah/psalm/actions/runs/46205711543) |
| [`5ae5547150`](https://github.com/vimeo/psalm/commit/5ae5547150b3b097f8027e64770abaf1a5ef761c) → [`4303c7dbbc`](https://github.com/vimeo/psalm/commit/4303c7dbbc23efaac3d988707b4acf4d5508a9cc) | 104 | -6.0 % / -4.2 % | +0.6 % / +3.6 % | 94 | [run](https://github.com/orklah/psalm/actions/runs/46205288230) |
| [`9c011f73d6`](https://github.com/vimeo/psalm/commit/9c011f73d6b19042c929a78fbd8e8d5f8d6f891a) → [`5ae5547150`](https://github.com/vimeo/psalm/commit/5ae5547150b3b097f8027e64770abaf1a5ef761c) | 371 | +1.1 % / +0.0 % | +3.5 % / -0.1 % | 353 | [run](https://github.com/orklah/psalm/actions/runs/46204890056) |
| [`9c011f73d6`](https://github.com/vimeo/psalm/commit/9c011f73d6b19042c929a78fbd8e8d5f8d6f891a) → [`5ae5547150`](https://github.com/vimeo/psalm/commit/5ae5547150b3b097f8027e64770abaf1a5ef761c) | 371 | +1.1 % / +0.0 % | +3.7 % / -0.1 % | 353 | [run](https://github.com/orklah/psalm/actions/runs/46204449941) |

## Plus fortes hausses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#15315](https://github.com/vimeo/psalm/pull/15315) | 2026-11-29 | fix(extensions): defined() of a class constant guards the extension o… | +0.0 % | +0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213345011) |
| [#15331](https://github.com/vimeo/psalm/pull/15331) | 2026-11-28 | Forget the detached mark of a reference when it is rebound or released | +0.0 % | +0.1 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198278309) |
| [#15365](https://github.com/vimeo/psalm/pull/15365) | 2026-11-28 | perf(loops): a property not in scope at the start of a pass doesn't t… | +0.0 % | -1.0 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46197854543) |
| [#14642](https://github.com/vimeo/psalm/pull/14642) | 2026-11-24 | fix(arrays): a write under an unknown key or an append keeps the shape | +0.0 % | +0.2 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46202630596) [2](https://github.com/orklah/psalm/actions/runs/46203054473) |
| [#15321](https://github.com/vimeo/psalm/pull/15321) | 2026-11-29 | fix(constants): a circular class constant as a template default no lo… | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46212947245) |
| [#13762](https://github.com/vimeo/psalm/pull/13762) | 2026-11-14 | A possibly undefined variable reads and reconciles as null when undef… | +0.0 % | -0.2 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46219900027) |
| [#12932](https://github.com/vimeo/psalm/pull/12932) | 2026-11-08 | fix(scanner): suppress MissingClassConstType on the class | +0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46217229672) |
| [#13233](https://github.com/vimeo/psalm/pull/13233) | 2026-11-08 | fix(cli): only a SARIF report keeps a taint analysis in GitHub Action… | +0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46219081850) |
| [`08d5ae5742`](https://github.com/vimeo/psalm/commit/08d5ae5742ae7ac739924881021d10b8abb0ced4) | 2026-11-11 | Update the files composer build generates | +0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46219518324) |
| [#13627](https://github.com/vimeo/psalm/pull/13627) | 2026-11-13 | fix(control-flow): preserve outer loop exits across switch cases #136… | +0.0 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46199997568) [2](https://github.com/orklah/psalm/actions/runs/46200372502) [3](https://github.com/orklah/psalm/actions/runs/46214749785) |
| [#12830](https://github.com/vimeo/psalm/pull/12830) | 2026-11-15 | fix(assertions): a nullsafe fetch identical to a non-null variable as… | +0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46200792266) [2](https://github.com/orklah/psalm/actions/runs/46201209515) |
| [#14485](https://github.com/vimeo/psalm/pull/14485) | 2026-11-21 | Report an override that widens or drops the native type of a class co… | +0.0 % | +0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46201605495) [2](https://github.com/orklah/psalm/actions/runs/46202108952) |
| [#13793](https://github.com/vimeo/psalm/pull/13793) | 2026-11-15 | Keep getter results after calls to methods whose body writes nothing | -0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46220325545) |

## Plus fortes baisses de mémoire

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15327](https://github.com/vimeo/psalm/pull/15327) | 2026-11-28 | Only look for isset-guarded properties when the constructor returns e… | -0.0 % | -0.2 % | tempest +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198778455) |
| [#15367](https://github.com/vimeo/psalm/pull/15367) | 2026-11-28 | Don't narrow the receiver of a method call when an argument writes it… | -0.0 % | +0.2 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46214226689) [2](https://github.com/orklah/psalm/actions/runs/46218303172) |
| [`1b108d28a5`](https://github.com/vimeo/psalm/commit/1b108d28a5a9259de8ca916ae3a533124980dc10) | 2026-11-24 | Update the files composer build generates | -0.0 % | +0.1 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216055004) |
| [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | 2026-11-28 | Update the files composer build generates | -0.0 % | -0.1 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46197340235) |
| [#13286](https://github.com/vimeo/psalm/pull/13286) | 2026-11-14 | fix(isset): isset() on a typed property of a class without a construc… | -0.0 % | -0.7 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46217942889) |
| [#13793](https://github.com/vimeo/psalm/pull/13793) | 2026-11-15 | Keep getter results after calls to methods whose body writes nothing | -0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46220325545) |
| [#14485](https://github.com/vimeo/psalm/pull/14485) | 2026-11-21 | Report an override that widens or drops the native type of a class co… | +0.0 % | +0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46201605495) [2](https://github.com/orklah/psalm/actions/runs/46202108952) |
| [#12830](https://github.com/vimeo/psalm/pull/12830) | 2026-11-15 | fix(assertions): a nullsafe fetch identical to a non-null variable as… | +0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46200792266) [2](https://github.com/orklah/psalm/actions/runs/46201209515) |
| [#13627](https://github.com/vimeo/psalm/pull/13627) | 2026-11-13 | fix(control-flow): preserve outer loop exits across switch cases #136… | +0.0 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46199997568) [2](https://github.com/orklah/psalm/actions/runs/46200372502) [3](https://github.com/orklah/psalm/actions/runs/46214749785) |
| [`08d5ae5742`](https://github.com/vimeo/psalm/commit/08d5ae5742ae7ac739924881021d10b8abb0ced4) | 2026-11-11 | Update the files composer build generates | +0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46219518324) |
| [#13233](https://github.com/vimeo/psalm/pull/13233) | 2026-11-08 | fix(cli): only a SARIF report keeps a taint analysis in GitHub Action… | +0.0 % | -0.2 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46219081850) |
| [#12932](https://github.com/vimeo/psalm/pull/12932) | 2026-11-08 | fix(scanner): suppress MissingClassConstType on the class | +0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46217229672) |
| [#13762](https://github.com/vimeo/psalm/pull/13762) | 2026-11-14 | A possibly undefined variable reads and reconciles as null when undef… | +0.0 % | -0.2 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46219900027) |

## Plus fortes hausses de temps

| Étape | Date | Sujet | Mémoire | Temps | Pire projet (mémoire) | Mesures |
|---|---|---|---|---|---|---|
| [#13536](https://github.com/vimeo/psalm/pull/13536) | 2026-11-13 | [7.x] Keep taint graph nodes as compact rows: worker results ~600 MB … | -4.2 % | +4.2 % | webmozarts-assert +1.2 % | [1](https://github.com/orklah/psalm/actions/runs/46199173542) [2](https://github.com/orklah/psalm/actions/runs/46199587894) [3](https://github.com/orklah/psalm/actions/runs/46217627295) |
| [#15235](https://github.com/vimeo/psalm/pull/15235) | 2026-11-29 | Read more PHPDoc forms (constant masks with *, self:: and static:: in… | +0.0 % | +0.8 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213814152) |
| [#15321](https://github.com/vimeo/psalm/pull/15321) | 2026-11-29 | fix(constants): a circular class constant as a template default no lo… | +0.0 % | +0.5 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46212947245) |
| [#12547](https://github.com/vimeo/psalm/pull/12547) | 2026-11-13 | Fix: method with an unknown parameter class is analysed when its file… | -0.0 % | +0.5 % | webmozarts-assert +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216517854) |
| [#15315](https://github.com/vimeo/psalm/pull/15315) | 2026-11-29 | fix(extensions): defined() of a class constant guards the extension o… | +0.0 % | +0.4 % | phpunit +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46213345011) |
| [#13793](https://github.com/vimeo/psalm/pull/13793) | 2026-11-15 | Keep getter results after calls to methods whose body writes nothing | -0.0 % | +0.4 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46220325545) |
| [#12932](https://github.com/vimeo/psalm/pull/12932) | 2026-11-08 | fix(scanner): suppress MissingClassConstType on the class | +0.0 % | +0.3 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46217229672) |
| [#14642](https://github.com/vimeo/psalm/pull/14642) | 2026-11-24 | fix(arrays): a write under an unknown key or an append keeps the shape | +0.0 % | +0.2 % | monolog +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46202630596) [2](https://github.com/orklah/psalm/actions/runs/46203054473) |
| [#15367](https://github.com/vimeo/psalm/pull/15367) | 2026-11-28 | Don't narrow the receiver of a method call when an argument writes it… | -0.0 % | +0.2 % | wordpress +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46214226689) [2](https://github.com/orklah/psalm/actions/runs/46218303172) |
| [`1b108d28a5`](https://github.com/vimeo/psalm/commit/1b108d28a5a9259de8ca916ae3a533124980dc10) | 2026-11-24 | Update the files composer build generates | -0.0 % | +0.1 % | psl +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46216055004) |
| [#15331](https://github.com/vimeo/psalm/pull/15331) | 2026-11-28 | Forget the detached mark of a reference when it is rebound or released | +0.0 % | +0.1 % | php-parser +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46198278309) |
| [#14485](https://github.com/vimeo/psalm/pull/14485) | 2026-11-21 | Report an override that widens or drops the native type of a class co… | +0.0 % | +0.1 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46201605495) [2](https://github.com/orklah/psalm/actions/runs/46202108952) |
| [#13627](https://github.com/vimeo/psalm/pull/13627) | 2026-11-13 | fix(control-flow): preserve outer loop exits across switch cases #136… | +0.0 % | -0.0 % | amphp-amp +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46199997568) [2](https://github.com/orklah/psalm/actions/runs/46200372502) [3](https://github.com/orklah/psalm/actions/runs/46214749785) |
| [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) | 2026-11-28 | Update the files composer build generates | -0.0 % | -0.1 % | drupal +0.0 % | [1](https://github.com/orklah/psalm/actions/runs/46197340235) |
| [#13539](https://github.com/vimeo/psalm/pull/13539) | 2026-11-25 | [7.x] Report taint flows after the resolution's fixed point: resoluti… | +0.5 % | -0.1 % | drupal +2.9 % | [1](https://github.com/orklah/psalm/actions/runs/46203573357) [2](https://github.com/orklah/psalm/actions/runs/46203973505) |

## Dernières mesures

| Date (UTC) | Type | Base → head | Mémoire | Temps | Verdict | Run |
|---|---|---|---|---|---|---|
| 2026-11-29 03:34:36 | span (32 steps) | [`f9c2a56b71`](https://github.com/vimeo/psalm/commit/f9c2a56b71efcadd0c05658f6fb5b38bf9b0ee29) → [`306b998fcd`](https://github.com/vimeo/psalm/commit/306b998fcd46b5ac90d9edb3b000f698ff0b631b) | -0.0 % | +0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46220662124) |
| 2026-11-29 03:30:21 | step (inside an unexplained span) | [`c5b9236013`](https://github.com/vimeo/psalm/commit/c5b92360136afdde9ae54e054a146df9eaac4d21) → [`3c6e279f2c`](https://github.com/vimeo/psalm/commit/3c6e279f2cdb841fd8ade4a29c6c73e667173623) | -0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46220325545) |
| 2026-11-29 03:25:56 | step (inside an unexplained span) | [`dad9fdb801`](https://github.com/vimeo/psalm/commit/dad9fdb801885e30fc1413641e298e768afe6a92) → [`58f3522ecc`](https://github.com/vimeo/psalm/commit/58f3522eccb7a07136fd63c0175df7d7f49880d7) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46219900027) |
| 2026-11-29 03:20:18 | step (random unmeasured step) | [`957f0f7212`](https://github.com/vimeo/psalm/commit/957f0f72127e500852ec716759f23db3328042b5) → [`08d5ae5742`](https://github.com/vimeo/psalm/commit/08d5ae5742ae7ac739924881021d10b8abb0ced4) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46219518324) |
| 2026-11-29 03:15:19 | step (random unmeasured step) | [`37c3ba5b48`](https://github.com/vimeo/psalm/commit/37c3ba5b4821dcc2011436aecc51d31e454e69f3) → [`6eac666cf5`](https://github.com/vimeo/psalm/commit/6eac666cf5af4e4b2b3d8f42f6a23da218d4c21c) | +0.0 % | -0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46219081850) |
| 2026-11-29 03:09:38 | aa (same commit on both sides (noise)) | [`2863c1f6f7`](https://github.com/vimeo/psalm/commit/2863c1f6f741b1dc1cd486e29b63d3028d55b73a) → [`2863c1f6f7`](https://github.com/vimeo/psalm/commit/2863c1f6f741b1dc1cd486e29b63d3028d55b73a) | +0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46218713061) |
| 2026-11-29 03:04:52 | control (repeat a measured step) | [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) → [`b36a22dc3d`](https://github.com/vimeo/psalm/commit/b36a22dc3dcae086078a0e53d4fd237f9aeaf52a) | -0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46218303172) |
| 2026-11-29 02:59:44 | step (inside an unexplained span) | [`a0b087cda3`](https://github.com/vimeo/psalm/commit/a0b087cda34b9a9cf4931426bbfc640505e98fa8) → [`3ad5b6b6db`](https://github.com/vimeo/psalm/commit/3ad5b6b6db2d95c15f309ffea618cbec73c0bedd) | -0.0 % | -0.7 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46217942889) |
| 2026-11-29 02:54:41 | control (repeat a measured step) | [`5137f40b1f`](https://github.com/vimeo/psalm/commit/5137f40b1fdd4211fd4e7f2bfc358768c42e5dd4) → [`cc077f504d`](https://github.com/vimeo/psalm/commit/cc077f504d5580fdba3e2e6f8376ca00bbb4cccd) | -4.2 % | +3.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46217627295) |
| 2026-11-29 02:50:17 | step (inside an unexplained span) | [`5f0a5c3252`](https://github.com/vimeo/psalm/commit/5f0a5c32525ee169f4a5e8a48dfa30ff5b6c1124) → [`0e5a4e818a`](https://github.com/vimeo/psalm/commit/0e5a4e818a5558c127b51f5c944732b00d1e65ba) | +0.0 % | +0.3 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46217229672) |
| 2026-11-29 02:44:59 | span (32 steps) | [`8033ab13b4`](https://github.com/vimeo/psalm/commit/8033ab13b4e496324b5b107a1a9dbf9acc950879) → [`7320ad4dc8`](https://github.com/vimeo/psalm/commit/7320ad4dc8925074699366814eeef1abc4cb9e13) | +0.1 % | -0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46216941885) |
| 2026-11-29 02:40:59 | step (random unmeasured step) | [`d18386a5fa`](https://github.com/vimeo/psalm/commit/d18386a5fab7a6c6c0049ae1ee3642fec7e26528) → [`5eb3adffc6`](https://github.com/vimeo/psalm/commit/5eb3adffc629cc237d01832ce1c141b95782fe73) | -0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46216517854) |
| 2026-11-29 02:35:27 | step (inside an unexplained span) | [`3b0dfbe136`](https://github.com/vimeo/psalm/commit/3b0dfbe136a9ab53fd083c7408d08506ed15925a) → [`1b108d28a5`](https://github.com/vimeo/psalm/commit/1b108d28a5a9259de8ca916ae3a533124980dc10) | -0.0 % | +0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46216055004) |
| 2026-11-29 02:29:48 | span (8 steps) | [`12b26e8a5f`](https://github.com/vimeo/psalm/commit/12b26e8a5fd15ddc70523877367539ab0a7e1c3b) → [`0d31b05c3b`](https://github.com/vimeo/psalm/commit/0d31b05c3bb0a99c3af9f5e8dd12761314d812fd) | +0.0 % | +0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46215619936) |
| 2026-11-29 02:24:05 | aa (same commit on both sides (noise)) | [`e7728f17f5`](https://github.com/vimeo/psalm/commit/e7728f17f55bbdc26640be279a11c05446e7410e) → [`e7728f17f5`](https://github.com/vimeo/psalm/commit/e7728f17f55bbdc26640be279a11c05446e7410e) | +0.0 % | -0.1 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46215137145) |
| 2026-11-29 02:17:57 | control (repeat a measured step) | [`5eb3adffc6`](https://github.com/vimeo/psalm/commit/5eb3adffc629cc237d01832ce1c141b95782fe73) → [`2380fbada2`](https://github.com/vimeo/psalm/commit/2380fbada2de39ef28a43984b31da353675f2d92) | +0.0 % | -0.6 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46214749785) |
| 2026-11-29 02:12:58 | step (new merge) | [`29080c16b7`](https://github.com/vimeo/psalm/commit/29080c16b766f4864177a4632501e83f74648205) → [`b36a22dc3d`](https://github.com/vimeo/psalm/commit/b36a22dc3dcae086078a0e53d4fd237f9aeaf52a) | -0.0 % | +0.2 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46214226689) |
| 2026-11-29 02:06:22 | step (new merge) | [`b36a22dc3d`](https://github.com/vimeo/psalm/commit/b36a22dc3dcae086078a0e53d4fd237f9aeaf52a) → [`0cc973b778`](https://github.com/vimeo/psalm/commit/0cc973b7781019a41ac857a23f9a58e793918eb3) | +0.0 % | +0.8 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46213814152) |
| 2026-11-29 02:01:08 | step (new merge) | [`0cc973b778`](https://github.com/vimeo/psalm/commit/0cc973b7781019a41ac857a23f9a58e793918eb3) → [`54a95284fc`](https://github.com/vimeo/psalm/commit/54a95284fcd13eeaa225226b22f4ef104c921b35) | +0.0 % | +0.4 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46213345011) |
| 2026-11-29 01:54:57 | step (new merge) | [`54a95284fc`](https://github.com/vimeo/psalm/commit/54a95284fcd13eeaa225226b22f4ef104c921b35) → [`36c827380c`](https://github.com/vimeo/psalm/commit/36c827380c598f0c3ed13bed3930d63a6fced70a) | +0.0 % | +0.5 % | pass | [run](https://github.com/orklah/psalm/actions/runs/46212947245) |

<!-- generated:end -->
