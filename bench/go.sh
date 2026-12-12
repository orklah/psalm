#!/bin/bash
# Commits bench.env, starts the bench and waits for its report (run in the background, or with a 10 min timeout and
# again with --wait). Uses git only: never poll the GitHub API.
cd "$(dirname "$0")/.." || exit 1
b=$(git branch --show-current)
if [ "${1:-}" != --wait ]; then git add -A; git commit -q --allow-empty -m "Bench"; git push -q fork "HEAD:refs/heads/$b" || exit 1; fi
sha=$(git rev-parse HEAD)
for ((i = 0; i < 150; i++)); do
    if git fetch -q fork "+refs/heads/results/$b:refs/remotes/fork/results/$b" 2>/dev/null && git show "fork/results/$b:run.txt" | grep -q "$sha"; then
        git show "fork/results/$b:run.txt"; git show "fork/results/$b:report.txt"; exit 0
    fi
    sleep 20
done
echo "still running: bash bench/go.sh --wait"; exit 1
