<h1 align="center">
    <img src="https://raw.githubusercontent.com/Zwuiix-cmd/Lazuli/refs/heads/main/icon.png" alt="Logo Lazuli" width="150" />
    <br>
    Lazuli
</h1>

<p align="center">
    <a><img src="https://img.shields.io/badge/php-8.3+-informational" alt="PHP 8.3 or newer"></a>
    <a href="https://github.com/Zwuiix-cmd/Lazuli/releases"><img alt="GitHub release (latest SemVer)" src="https://img.shields.io/github/v/release/Zwuiix-cmd/Lazuli?label=release&sort=semver"></a>
    <a href="https://discord.gg/KCm6rUFXbJ"><img src="https://img.shields.io/badge/Discord-Join-7289da?logo=discord&logoColor=white" alt="Discord"></a>
</p>

<p align="center">
    <a href="https://github.com/Zwuiix-cmd/Lazuli/graphs/contributors">
        <img src="https://contrib.rocks/image?repo=Zwuiix-cmd/Lazuli&max=500" alt="Contributors" />
    </a>
</p>

---

**Lazuli** is a PocketMine-MP plugin designed to expand your server's building possibilities by adding a massive collection of missing vanilla block variants. From concrete slabs to obsidian fences, Lazuli introduces the blocks that builders have always wanted in the base game.

Lazuli uses [Nexly 1.0.7](https://github.com/Zwuiix-cmd/Nexly/releases/tag/v1.0.7) to register slabs, stairs, fences, gates, and walls. Place both plugin PHARs in the server's `plugins/` directory.

The release was tested with Axolotl-PM 5.49.0 and PHP 8.5. The published Nexly 1.0.7 PHAR uses PHP 8.3 syntax. On Axolotl-PM 5.53.2, the `calcite_slab` alias conflict prevents both Lazuli 1.0.0 and 1.0.1 from starting.

### Features
* **Massive Expansion:** Adds hundreds of missing variants for nature, nether, end, and stone blocks.
* **Colorful:** Full support for all 16 dye colors on blocks like Wool and Concrete.
* **Powered by Nexly:** Built on top of a solid foundation for optimal custom block handling.

---

## Building from source

Run `composer make` with PHP 8.5 to produce `Lazuli.phar`. The compiler downloads the pinned remote-pack and SimplePacketHandler tags and bundles both libraries. To build against a local remote-pack checkout before its tag is published, set `LAZULI_REMOTE_PACK_DIR` to the checkout path.

## Contributing
Pull requests are welcome. For major changes, please open an issue first to discuss what you would like to change.

## License
This project is licensed under the [Apache License 2.0](LICENSE).

---

<a href="https://www.star-history.com/?repos=Zwuiix-cmd%2FLazuli&type=timeline&logscale=&legend=top-left">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://api.star-history.com/svg?repos=Zwuiix-cmd/Lazuli&type=Date&theme=dark" />
    <source media="(prefers-color-scheme: light)" srcset="https://api.star-history.com/svg?repos=Zwuiix-cmd/Lazuli&type=Date" />
    <img alt="Star History Chart" src="https://api.star-history.com/svg?repos=Zwuiix-cmd/Lazuli&type=Date" />
  </picture>
</a>
