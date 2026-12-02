#!/bin/bash
# Prepares a machine to be one of Barney's work hosts. Run once, as root, with the line Barney shows
# on the host's page, which downloads this file from GitHub and runs it as:
#
#   bash -s <unix user> <Barney's ed25519 public key, its base64 part>
#
# Barney's key is allowed one thing only, `docker system dial-stdio` (the same restriction as the
# Hosts context's Host::authorizedKeysLine()).
#
# On Debian or Ubuntu, on x86-64, it installs what is missing, each from its own source: SSH's
# server, curl, iproute2 and jq from the distribution (Sysbox's installer uses the last two);
# Docker Engine from Docker's apt repository for that distribution (Docker's own instructions);
# Sysbox from its release on GitHub, the version pinned here, its file checked against the SHA-256
# the release publishes. Then it creates the unix user, lets it use Docker, allows Barney's key to
# talk to Docker and nothing else, raises the kernel settings the projects' services need (memory
# maps, file watchers), and prints the machine's SSH key fingerprint. What is already
# there is left as it is, so it is safe to run again. It refuses, saying why, a system other than
# Linux (a Mac runs no Sysbox), a processor other than x86-64 (the AI programs are installed from
# their x86-64 Linux builds) and a distribution other than Debian or Ubuntu (Sysbox publishes
# packages for those two only).
set -eu

# The whole script is one function, run after bash has read all of it: it arrives on bash's
# standard input, which nothing it runs may read from (main's input is /dev/null).
main() {
SYSBOX_VERSION=0.7.2
SYSBOX_SHA256=50cde0e1124c2f028792ca66ab6b3949730ec38768dca1ef93d669802275ddd9

user=${1:-}
key=${2:-}
[[ $user =~ ^[a-z_][a-z0-9_-]{0,31}$ ]] || { echo "Barney: give the unix user first, as the line on the host's page does."; exit 1; }
[[ $key =~ ^AAAAC3NzaC1lZDI1NTE5[A-Za-z0-9+/]+=*$ ]] || { echo "Barney: give Barney's key second, as the line on the host's page does."; exit 1; }
key_line="restrict,command=\"docker system dial-stdio\" ssh-ed25519 $key barney"

[ "$(uname -s)" = Linux ] || { echo "Barney: this machine runs $(uname -s). A host must run Linux; on a Mac, add a Linux virtual machine as the host instead."; exit 1; }
[ "$(uname -m)" = x86_64 ] || { echo "Barney: this machine has a $(uname -m) processor. A host needs a 64-bit Intel or AMD one (x86-64)."; exit 1; }
[ "$(id -u)" = 0 ] || { echo "Barney: run this as root."; exit 1; }
. /etc/os-release
case "${ID:-}" in
	debian|ubuntu) ;;
	*) echo "Barney: ${PRETTY_NAME:-this system} is not supported. A host runs Debian or Ubuntu."; exit 1;;
esac

export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q ca-certificates curl iproute2 jq openssh-server

if ! command -v docker >/dev/null; then
	echo "Barney: installing Docker Engine from Docker's repository for $ID."
	install -m 0755 -d /etc/apt/keyrings
	curl -fsSL "https://download.docker.com/linux/$ID/gpg" -o /etc/apt/keyrings/docker.asc
	chmod a+r /etc/apt/keyrings/docker.asc
	echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/$ID ${UBUNTU_CODENAME:-$VERSION_CODENAME} stable" > /etc/apt/sources.list.d/docker.list
	apt-get update -q
	apt-get install -y -q docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi

if ! docker info --format '{{json .Runtimes}}' 2>/dev/null | grep -q sysbox-runc; then
	echo "Barney: installing Sysbox $SYSBOX_VERSION. Docker restarts once; containers set to restart come back."
	package="sysbox-ce_${SYSBOX_VERSION}.linux_amd64.deb"
	dir=$(mktemp -d)
	curl -fsSL -o "$dir/$package" "https://github.com/nestybox/sysbox/releases/download/v$SYSBOX_VERSION/$package"
	echo "$SYSBOX_SHA256  $dir/$package" | sha256sum -c --quiet || { echo "Barney: the Sysbox package does not match its published checksum. Nothing was installed."; exit 1; }
	apt-get install -y -q "$dir/$package"
	rm -rf "$dir"
fi

id "$user" >/dev/null 2>&1 || useradd --create-home --shell /bin/bash "$user"
home=$(getent passwd "$user" | cut -d: -f6)
usermod -aG docker "$user"
install -d -o "$user" -g "$user" -m 700 "$home/.ssh"
touch "$home/.ssh/authorized_keys"
grep -qF " ssh-ed25519 $key " "$home/.ssh/authorized_keys" || echo "$key_line" >> "$home/.ssh/authorized_keys"
chown "$user:$user" "$home/.ssh/authorized_keys"
chmod 600 "$home/.ssh/authorized_keys"
systemctl enable --now ssh >/dev/null 2>&1 || true

# What the projects' own services ask of the kernel, which a container cannot set for itself:
# room for Elasticsearch's and OpenSearch's memory maps, and enough file watchers for the dev
# servers of several projects at once. Only ever raised, never lowered.
raise() {
	current=$(sysctl -n "$1" 2>/dev/null || echo 0)
	if [ "$current" -lt "$2" ]; then echo "$1=$2"; fi
}
settings=$(raise vm.max_map_count 262144; raise fs.inotify.max_user_watches 524288; raise fs.inotify.max_user_instances 1024)
if [ -n "$settings" ]; then
	printf '# Written by Barney (prepare-host.sh): what the services of its projects need.\n%s\n' "$settings" > /etc/sysctl.d/90-barney.conf
	sysctl --system >/dev/null 2>&1 || true
fi

echo "Barney: this machine is ready. Its SSH key, to compare with the one Barney shows:"
ssh-keygen -l -E sha256 -f /etc/ssh/ssh_host_ed25519_key.pub
}

main "$@" </dev/null
