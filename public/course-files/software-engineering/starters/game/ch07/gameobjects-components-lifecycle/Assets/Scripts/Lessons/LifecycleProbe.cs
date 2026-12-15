using UnityEngine;

// An experiment: it writes to the Console when Unity calls each event function,
// so you can SEE the order. Put it on two GameObjects with different labels.
public class LifecycleProbe : MonoBehaviour
{
    // [SerializeField] shows a private field in the Inspector, so each copy can have its own label.
    [SerializeField] private string label = "Probe";

    private int updates;
    private int fixedUpdates;
    private float secondTimer;

    private void Awake()
    {
        Debug.Log($"{label}: Awake (frame {Time.frameCount})");
    }

    // TODO 1: add OnEnable(). Log "<label>: OnEnable (frame N)" like Awake does.

    private void Start()
    {
        Debug.Log($"{label}: Start (frame {Time.frameCount})");
    }

    // TODO 2: add FixedUpdate(). Count how many times it runs: add 1 to fixedUpdates.

    private void Update()
    {
        // TODO 3: count this frame (add 1 to updates), and add the frame's time to secondTimer.
        //         Hint: Time.deltaTime is the number of seconds the last frame took.

        // TODO 4: when secondTimer reaches 1 second, log one line:
        //         "<label>: in the last second, Update ran U times and FixedUpdate ran F times"
        //         Then set both counters back to 0 and take 1 second off secondTimer.
    }

    // TODO 5: add OnDisable(). Log "<label>: OnDisable (frame N)".
}
