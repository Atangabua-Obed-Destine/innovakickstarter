using UnityEngine;

// Opens the kiosk's shutter when the player walks up, and closes it when they leave.
// The Animator plays the clips. This script only sets ONE parameter: the Bool "IsOpen".
// Put it on the trigger zone in front of the kiosk (a Box Collider with Is Trigger ticked).
public class ShopShutter : MonoBehaviour
{
    [SerializeField] Animator shutterAnimator;   // the Animator on the Shutter object

    // Turn the parameter name into a number once. A typo here fails silently, so copy the name from the Animator window.
    static readonly int IsOpenId = Animator.StringToHash("IsOpen");

    void OnTriggerEnter(Collider other)
    {
        // TODO 1: if the player walked in (tag "Player"), set the Bool IsOpen to true on shutterAnimator. Use IsOpenId.
    }

    void OnTriggerExit(Collider other)
    {
        // TODO 2: if the player walked out, set IsOpen back to false.
    }
}
