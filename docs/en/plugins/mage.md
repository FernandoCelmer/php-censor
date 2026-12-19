Plugin Mage
===========

Triggers a deployment of the project to run via [Mage](https://github.com/andres-montanez/Magallanes) (Magallanes).

Configuration
-------------

Mage must be installed locally in your project as it is not provided by Action CI PHP.

### Options

* **env** [string, required] - The environment name.

### Examples

```yml
success:
    mage_step:
        plugin: mage
        env: production
```
