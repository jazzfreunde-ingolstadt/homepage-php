# Dev-container seccomp profile

`seccomp.json` is based on [Moby's default Docker seccomp profile at revision 8c7b0d245fcc96dcb12ded02e1c2a976933cda90](https://github.com/moby/profiles/blob/8c7b0d245fcc96dcb12ded02e1c2a976933cda90/seccomp/default.json), distributed under the [Apache License 2.0](https://github.com/moby/profiles/blob/8c7b0d245fcc96dcb12ded02e1c2a976933cda90/LICENSE).

It additionally permits `clone` with `CLONE_NEWUSER`, `unshare(CLONE_NEWUSER)`, `mount`, `umount2`, and `pivot_root` so Codex's Bubblewrap sandbox can create and configure nested namespaces. Docker's default capability restrictions still apply, but this profile relaxes the default syscall filter. It is a snapshot and does not automatically receive Docker's future seccomp-profile updates; review it against upstream when updating Docker.
