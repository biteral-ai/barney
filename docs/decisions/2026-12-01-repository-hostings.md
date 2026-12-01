# A project's repository: given by any address, on GitHub, GitLab, Bitbucket or a server of one's own

Decided by the owner, 2026-12-01. Until then a repository was a GitHub SSH address only, with
GitHub's key pinned in the Docker adapter.

## The address

The owner gives the repository the way it comes to hand: its page (`https://github.com/owner/name`,
any page under it), its HTTPS clone address (with or without `.git`; Bitbucket's carries the
person's name) or its SSH address (`git@server:path.git`, `ssh://user@server:port/path.git`).
Barney keeps the SSH address it clones with and where the repository is kept. Anything that could
carry an option, a path that climbs, or a web address on another server is refused.

## The project's name

A new project is called after its repository (`litmind-web`), its key made from that name; the
add form asks for no name. The pencil beside its title renames it (the shared name dialog); its key
stays, and with it its addresses and its container's name.

## Starting from scratch

Projects always start from one of the owner's repositories; to start from scratch, they create an
empty one first. An empty repository clones; a fetch merges only when the repository has
something to merge; and with no setup command (nothing found, none given) the setup step finds
nothing to run and the environment is ready.

## Always over SSH

Every repository is cloned over SSH with the environment's read-only deploy key, never over HTTPS:
a private repository over HTTPS needs a token, which is tied to a person's account, expires, and
would sit in the container's git settings where the agent can read it. A deploy key belongs to one
repository, only reads, and is taken away from that repository's settings.

## The hostings

Each is its own class behind the `GitHostings` port (`Infrastructure/Git`): the addresses it
reads, the key its server publishes, the page where a deploy key is added.

- **GitHub**, **GitLab.com** and **Bitbucket Cloud**: their servers' ED25519 keys are kept in their
  classes as each publishes them (GitHub's API, GitLab's and Atlassian's documentation; checked
  against what the servers answered on 2026-12-01), and trusted as they are. The page links to
  where the deploy key is added (Bitbucket calls it an access key; it only reads).
- **A server of one's own** (a bare repository over SSH, a GitLab, Gitea or Forgejo of one's own):
  any SSH address on a server none of the others runs. It publishes no key: the clone step reads
  the key the server answers with from the project's container and clones nothing; the page shows
  its fingerprint and the command that prints the server's own (`ssh-keygen -lf
  /etc/ssh/ssh_host_ed25519_key.pub`, run there); "It matches" trusts that key,
  the one shown, and clones. The key is trusted for that server and port only: a repository moved
  to another server has its key read again, and a server answering with another key is refused
  ("the server answered with another key than the one trusted for it"). The deploy key goes into the
  keys of the account the address names; Barney has no page to link to.

Before each clone or fetch, the agent's `known_hosts` holds that one server's key and nothing else.

The page's details show where the repository is kept, with the hosting's mark.
