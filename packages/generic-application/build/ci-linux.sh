#!/bin/bash
set -euo pipefail
root=$(cd -- "$(dirname -- "$0")/.." && pwd -P)
if [[ "${1:-}" != --inside ]]; then
    [[ $# == 1 && "$(uname -s)" == Linux && "$(id -u)" != 0 ]]
    assets=$(realpath "$1")
    [[ -f "$assets/build/manifest.json" && "$assets" != "$root" && "$assets" != "$root/"* ]]
    php "$root/build/verify-source.php"
    exec sudo -n unshare --net --mount --propagation private -- /bin/bash "$0" --inside "$(id -u)" "$(id -g)" "$assets"
fi
[[ $# == 4 && "$(id -u)" == 0 ]]
[[ "$2:$3" =~ ^[1-9][0-9]*:[1-9][0-9]*$ ]]
[[ "$(ip -o link show | awk -F ': ' '{print $2}')" == lo ]]
[[ -z "$(ip route show)$(ip -6 route show)" ]]
ip link set lo up
mount --rbind "$root" "$root"
mount -o remount,bind,ro "$root"
scratch=$(mktemp -d /tmp/property-generic-ci.XXXXXX)
chmod 0755 "$scratch"
mkdir -p "$scratch/state" "$scratch/media-state" "$scratch/fixtures"
assets="$4"
php_binary=$(command -v php)
probe=$(realpath "$(command -v ffprobe)")
ffmpeg=$(realpath "$(command -v ffmpeg)")
"$ffmpeg" -nostdin -v error -f lavfi -i color=c=blue:s=320x480:r=25 -f lavfi -i sine=frequency=440:sample_rate=44100 \
    -t 0.4 -c:v libx264 -pix_fmt yuv420p -threads 1 -c:a aac -movflags +faststart "$scratch/fixtures/synthetic-valid.mp4"
"$ffmpeg" -nostdin -v error -f lavfi -i color=c=red:s=320x480:r=25 \
    -t 0.4 -c:v mpeg4 -threads 1 -movflags +faststart "$scratch/fixtures/synthetic-unsupported.mp4"
chown -R "$2:$3" "$scratch/state" "$scratch/media-state" "$scratch/fixtures" "$assets"
chmod 0700 "$scratch/state" "$scratch/media-state" "$scratch/fixtures"
output=$(sudo -n -u "#$2" -g "#$3" -- env -i PATH=/usr/local/bin:/usr/bin:/bin APP_ENV=testing \
    "$php_binary" -d memory_limit=512M -d disable_functions=exec,passthru,proc_open,popen,shell_exec,system \
    "$root/build/check.php" "$scratch/state" "$assets")
printf '%s\n' "$output" | jq -e '
    .http_requests_sent == 0 and .external_processes_started == 0 and
    .full_application_coverage == false and .publication_ready == false and
    (.backoffice_staff.native_role_matrix|length) == 120 and
    (.custom_staff_pages.native_role_matrix|length) == 24 and
    .auction_manual_test_post.observation.successful_channels_requested_again == [] and
    .scheduler_lifecycle.external_requests == 0 and .auction_cleanup_command.external_requests == 0'
media=$(sudo -n -u "#$2" -g "#$3" -- env -i PATH=/usr/local/bin:/usr/bin:/bin APP_ENV=testing \
    "$php_binary" -d memory_limit=512M -d disable_functions=exec,passthru,popen,shell_exec,system \
    "$root/build/ready-video-media-check.php" "$scratch/media-state" "$assets" "$scratch/fixtures" "$probe")
printf '%s\n' "$media" | jq -e '
    (.ready_video_media_checks|length) == 11 and .original_bytes_unchanged == true and
    .http_requests_sent == 0 and .real_post_jobs == 0 and .only_fixture_storage == true'
python3 "$root/build/audit-generated-assets.py" "$assets"
