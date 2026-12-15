using UnityEngine;
using UnityEngine.InputSystem;

/// <summary>Shows the touch controls (the On-Screen Stick and friends) only where there is a touchscreen.
/// Keyboard players on a laptop never see a stick they cannot use.</summary>
public class ShowOnTouch : MonoBehaviour
{
    [SerializeField] private GameObject touchControls;

    private bool shown;

    private void Start()
    {
        // TODO 1: decide if this device can touch. Use the Input System: Touchscreen.current is null when there is
        //         no touchscreen. Also accept Application.isMobilePlatform (it is only a hint in a browser).
        //         Remember the answer in 'shown' and turn touchControls on or off.
    }

    private void Update()
    {
        // TODO 2: if the controls are not shown yet but a touchscreen has now appeared, show them (once).
        //         Keep this check cheap: it runs every frame.
    }
}
