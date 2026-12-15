using UnityEngine;
using UnityEngine.InputSystem;

// Moves the shopkeeper with the Input System's "Move" action:
// WASD, the arrow keys or a gamepad stick, as set up in InputSystem_Actions.
// Physics does the moving: this script only sets the Rigidbody2D's linear velocity.
// RequireComponent: Unity adds a Rigidbody2D when you add this script, and will not let you remove it.
[RequireComponent(typeof(Rigidbody2D))]
public class PlayerMovement : MonoBehaviour
{
    [SerializeField] private float speed = 5f; // world units per second

    private Rigidbody2D body;
    private InputAction moveAction;
    private Vector2 moveInput;

    private void Awake()
    {
        // TODO 1: keep a reference to this GameObject's Rigidbody2D in body.
        //         Hint: GetComponent<T>() finds a component on the same GameObject.
    }

    private void Start()
    {
        // TODO 2: find the "Move" action ONCE and keep it in moveAction.
        //         Hint: InputSystem.actions holds the project-wide actions (InputSystem_Actions).
        //         If it is not found, log an error with Debug.LogError(...) so the problem is easy to see.
    }

    private void Update()
    {
        // TODO 3: read the Move action as a Vector2 into moveInput.
        //         Keep its length at 1 or less, so that W + D (diagonal) is not faster than W alone.
        //         Do nothing harmful if moveAction is null.
    }

    private void FixedUpdate()
    {
        // TODO 4: move with physics: set the body's linear velocity from moveInput and speed.
        //         Careful: tutorials for older Unity versions use a property name that Unity 6 renamed.
    }

    private void OnDisable()
    {
        // When this script is switched off (for example when the day is over), stand still.
        moveInput = Vector2.zero;
        if (body != null)
        {
            body.linearVelocity = Vector2.zero;
        }
    }
}
