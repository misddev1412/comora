#!/bin/sh
# Creates one SFTP account per "name=admin email" pair in SFTP_ACCOUNTS, with the public key from /keys/<name>.pub.
set -eu

# www-data in the PHP image. The scheduler has to move the uploaded files.
owner=82
host_key=/etc/ssh/host-keys/ssh_host_ed25519_key

[ -f "$host_key" ] || ssh-keygen -q -t ed25519 -N '' -f "$host_key"
rm -rf /etc/ssh/authorized
mkdir -p /etc/ssh/authorized
chown root:root /srv/sftp
chmod 755 /srv/sftp /etc/ssh/authorized

for pair in $(printf '%s' "${SFTP_ACCOUNTS:-}" | tr -d ' ' | tr ',' ' '); do
    name=${pair%%=*}
    if ! printf '%s' "$name" | grep -Eqx '[a-z][a-z0-9-]{0,30}'; then
        echo "Skipping invalid account name: $name" >&2
        continue
    fi
    if [ ! -f "/keys/$name.pub" ]; then
        echo "Skipping $name: no public key" >&2
        continue
    fi
    if ! id "$name" >/dev/null 2>&1; then
        # "*" means no password can match, without locking the account.
        useradd -o -u "$owner" -g "$owner" -G sftp -M -d / -s /sbin/nologin -p '*' "$name"
    fi

    cp "/keys/$name.pub" "/etc/ssh/authorized/$name"
    chmod 644 "/etc/ssh/authorized/$name"
    home=/srv/sftp/$name
    mkdir -p "$home/cho-xu-ly" "$home/loi" "$home/da-xong"
    chown root:root "$home"
    chmod 755 "$home"
    chown "$owner:$owner" "$home/cho-xu-ly" "$home/loi" "$home/da-xong"
    echo "Account ready: $name"
done

exec /usr/sbin/sshd -D -e
