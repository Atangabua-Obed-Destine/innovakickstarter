using UnityEngine;
using UnityEngine.InputSystem;

// A football you roll with forces. Physics moves it; you only push.
// Compare it with the CharacterController person.
[RequireComponent(typeof(Rigidbody))]
public class BallRoller : MonoBehaviour
{
    [SerializeField] float force = 5f;
    [SerializeField] float jumpImpulse = 4f;
    [SerializeField] float groundCheckDistance = 0.6f;   // a little more than the ball's radius (0.5)

    [Header("Experiment (step 8)")]
    [Tooltip("WRONG ON PURPOSE: push in Update instead of FixedUpdate.")]
    [SerializeField] bool pushInUpdate = false;
    [Tooltip("-1 = as fast as the laptop can. Try 30, then 120.")]
    [SerializeField] int testFrameRate = -1;

    Rigidbody body;
    InputAction moveAction;
    InputAction jumpAction;
    Vector3 wantedDirection;   // filled in Update, used in FixedUpdate
    bool jumpRequested;
    float holdTime;            // how long "forward" has been held, for the experiment
    bool reported;

    void Awake() => body = GetComponent<Rigidbody>();

    void Start()
    {
        moveAction = InputSystem.actions.FindAction("Move");
        jumpAction = InputSystem.actions.FindAction("Jump");
        if (testFrameRate > 0)
        {
            QualitySettings.vSyncCount = 0;
            Application.targetFrameRate = testFrameRate;
        }
    }

    // Update: once per drawn frame. Read input here.
    void Update()
    {
        Vector2 input = moveAction.ReadValue<Vector2>();
        wantedDirection = Vector3.ClampMagnitude(new Vector3(input.x, 0f, input.y), 1f);  // world directions, to keep it simple
        if (jumpAction.WasPressedThisFrame()) jumpRequested = true;

        if (pushInUpdate) body.AddForce(wantedDirection * force);   // the wrong place: runs once per FRAME

        // Experiment: speed after holding "forward" for 2 seconds.
        holdTime = input.y > 0.5f ? holdTime + Time.deltaTime : 0f;
        if (holdTime >= 2f && !reported)
        {
            reported = true;
            string where = pushInUpdate ? "Update" : "FixedUpdate";
            Debug.Log($"Speed after 2 s: {body.linearVelocity.magnitude:F1} m/s (force in {where}, about {1f / Time.smoothDeltaTime:F0} fps)");
        }
        if (holdTime == 0f) reported = false;
    }

    // FixedUpdate: once per physics step (50 times a second by default), whatever the frame rate.
    void FixedUpdate()
    {
        // TODO 1: unless pushInUpdate is on, push the ball with body.AddForce(wantedDirection * force).

        // TODO 2: if a jump was requested: forget the request (set it back to false), then,
        //         only if the ball is on the ground, AddForce upwards with ForceMode.Impulse.
        //         On the ground = Physics.Raycast from the ball's centre, straight down, groundCheckDistance long.
    }
}
