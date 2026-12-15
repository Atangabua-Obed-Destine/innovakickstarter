using UnityEngine;

// Tells the character model's Animator how fast the player moves.
// Put it on the Player (the object with the CharacterController). The model is a CHILD of the Player.
// PlayerMover still does the moving: this script only reports, it never moves anything.
public class PlayerAnimator : MonoBehaviour
{
    [SerializeField] Animator animator;              // on the child model
    [SerializeField] CharacterController controller;
    [Tooltip("Seconds to blend a speed change, so idle -> walk does not snap.")]
    [SerializeField] float dampTime = 0.1f;

    static readonly int SpeedId = Animator.StringToHash("Speed");

    // Reset runs when you add the component in the Editor: it fills the slots for you.
    void Reset()
    {
        controller = GetComponent<CharacterController>();
        animator = GetComponentInChildren<Animator>();
    }

    void Update()
    {
        // TODO 1: work out the ground speed: take controller.velocity, ignore its up/down part (y = 0),
        //         and take the length of what is left. Why ignore y? Falling is not walking.

        // TODO 2: send it to the Animator with the SetFloat overload that damps:
        //         SetFloat(id, value, dampTime, deltaTime). Use SpeedId.
    }
}
