.. include:: ../Includes.txt

.. _installation:

============
Installation
============

..  contents::
    :local:
    :depth: 2

.. _installation-install:

Installing the Extension
========================

Install the extension using Composer and set up its database tables:

.. code-block:: bash

   composer require friendsoftypo3/interest
   typo3 extension:setup

To use a :ref:`webhook <reaction>` as entry point, you must also install the
`typo3/cms-reactions` system extension:

.. code-block:: bash

   composer require typo3/cms-reactions
   typo3 extension:setup

Next, :ref:`configure the extension <configuration>` and create a
:ref:`backend user with the necessary permissions <userts-access-mounts>`.

.. _installation-upgrade:

Upgrading
=========

After upgrading the extension, update the database tables and run the upgrade
wizards. You can run the wizards in the TYPO3 backend or on the command line:

.. code-block:: bash

   typo3 extension:setup
   typo3 upgrade:run

The extension includes these upgrade wizards:

**interest_hashApiTokens**
   Replaces REST API tokens stored in plain text with hashes. Existing tokens
   are not accepted until this wizard has been run. After that, they can be used
   as before.

**interest_reNamespaceDeferredOperations**
   Changes the namespace of deferred record operations from
   :php:`Pixelant\Interest` to :php:`FriendsOfTYPO3\Interest`.

**interest_removePendingRelationsWithEmptyRemoteId**
   Removes pending relations with an empty remote ID.
