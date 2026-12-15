# Touch Controls & the Android Build (Chapter 8, Market Rush)

`Assets/Scripts/UI/ShowOnTouch.cs`: TODO 1-2. Put it on your HUD canvas and drag the parent object
of your touch controls (the On-Screen Stick) into its Touch Controls field.

The On-Screen Stick itself needs no script from you: it is a component of the Input System package
(Add Component > On-Screen Stick). Set its Control Path to `<Gamepad>/leftStick`.

Never commit an APK: the Unity .gitignore already ignores `*.apk` and the `Builds/` folder.
